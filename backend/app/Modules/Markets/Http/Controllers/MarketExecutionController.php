<?php

namespace App\Modules\Markets\Http\Controllers;

use App\Modules\Core\Support\CurrentStructure;
use App\Modules\Documents\Services\DocumentNumbers;
use App\Modules\Markets\Models\Market;
use App\Modules\Markets\Models\MarketReceipt;
use App\Modules\Markets\Services\MarketPresenter;
use App\Modules\Markets\Support\MarketSteps;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Étapes 10 et 11 (administrateur) : livraisons et bordereaux, facture définitive,
 * encaissements et leur validation, réouverture d'un marché clôturé.
 */
class MarketExecutionController extends Controller
{
    public function __construct(private CurrentStructure $current) {}

    /** Nouvelle livraison : quantités livrées par article, au plus le reste à livrer ; un bordereau numéroté. */
    public function storeDelivery(Request $request, string $id, DocumentNumbers $numbers): JsonResponse
    {
        $market = $this->market($id, 'execution');
        abort_if($market->isDone('execution'), 409, "L'exécution est terminée : les livraisons ne peuvent plus changer.");

        $items = $market->wonLots()->flatMap->items->keyBy('id');
        $data = $request->validate([
            'delivered_on' => ['required', 'date'],
            'place' => ['nullable', 'string', 'max:255'],
            'receiver' => ['nullable', 'string', 'max:255'],
            'lines' => ['required', 'array'],
            'lines.*.item_id' => ['required', Rule::in($items->keys()->all())],
            'lines.*.quantity' => ['required', 'numeric', 'min:0', 'max:999999999'],
        ], [], ['delivered_on' => 'date de livraison', 'place' => 'lieu', 'receiver' => 'réceptionnaire', 'lines' => 'quantités livrées']);

        $done = $market->deliveredQuantities();
        $errors = [];
        foreach ($data['lines'] as $k => $line) {
            $item = $items[$line['item_id']];
            $left = round($item->awardedQuantity() - ($done[$item->id] ?? 0), 3);
            if ($line['quantity'] > $left) {
                $errors["lines.{$k}.quantity"] = "« {$item->designation} » : il reste ".rtrim(rtrim(number_format($left, 3, ',', ' '), '0'), ',').' à livrer.';
            }
        }
        $lines = collect($data['lines'])->filter(fn ($l) => $l['quantity'] > 0);
        if ($lines->isEmpty()) {
            $errors['lines'] = 'Saisissez au moins une quantité livrée.';
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        $delivery = DB::transaction(function () use ($market, $data, $lines, $numbers) {
            $delivery = $market->deliveries()->create([
                'number' => $numbers->next('delivery'),
                'delivered_on' => $data['delivered_on'],
                'place' => $data['place'] ?? null,
                'receiver' => $data['receiver'] ?? null,
                'created_by' => Auth::id(),
            ]);
            $delivery->lines()->createMany($lines->map(fn ($l) => ['market_item_id' => $l['item_id'], 'quantity' => $l['quantity']])->values()->all());

            return $delivery;
        });

        return $this->detail($market, ['delivery_id' => $delivery->id]);
    }

    /** Copie signée par le réceptionnaire, lieu, réceptionnaire. */
    public function updateDelivery(Request $request, string $id, string $delivery): JsonResponse
    {
        $market = $this->market($id, 'execution');
        $d = $market->deliveries()->findOrFail($delivery);
        $d->update($request->validate([
            'signed_file_id' => ['nullable', Rule::exists('files', 'id')->where('structure_id', $this->current->id())],
            'place' => ['sometimes', 'nullable', 'string', 'max:255'],
            'receiver' => ['sometimes', 'nullable', 'string', 'max:255'],
        ], [], ['signed_file_id' => 'bordereau signé']));

        return $this->detail($market);
    }

    /** Annule une livraison saisie par erreur (le numéro n'est pas réattribué). */
    public function destroyDelivery(string $id, string $delivery): JsonResponse
    {
        $market = $this->market($id, 'execution');
        abort_if($market->isDone('execution'), 409, "L'exécution est terminée : les livraisons ne peuvent plus changer.");
        $market->deliveries()->findOrFail($delivery)->delete();

        return $this->detail($market);
    }

    /** « Générer la facture définitive » : même contenu que la proforma, numérotation propre, attribuée une fois. */
    public function invoice(string $id, DocumentNumbers $numbers): JsonResponse
    {
        $market = $this->market($id, 'execution');
        if (! $market->proforma_number) {
            throw ValidationException::withMessages(['invoice' => 'Établissez d’abord la facture proforma (étape 6).']);
        }
        if (! $market->invoice_number) {
            $market->update(['invoice_number' => $numbers->next('invoice'), 'invoice_date' => now()->toDateString()]);
        }

        return $this->detail($market);
    }

    /** Encaissement reçu : comptabilisé seulement après validation par l'administrateur. */
    public function storeReceipt(Request $request, string $id): JsonResponse
    {
        $market = $this->market($id, 'paiement');
        abort_if($market->closed_at, 409, 'Le marché est clôturé.');
        $data = $request->validate([
            'kind' => ['nullable', Rule::in(MarketReceipt::KINDS)],
            'received_on' => ['required', 'date'],
            'amount' => ['required', 'integer', 'min:1', 'max:999999999999'],
            'mode' => ['required', Rule::in(MarketReceipt::MODES)],
            'reference' => ['nullable', 'string', 'max:255'],
            'file_id' => ['nullable', Rule::exists('files', 'id')->where('structure_id', $this->current->id())],
        ], [], ['received_on' => 'date', 'amount' => 'montant', 'mode' => 'mode de paiement', 'reference' => 'référence', 'file_id' => 'justificatif']);

        $market->receipts()->create($data + ['kind' => $data['kind'] ?? 'paiement', 'created_by' => Auth::id()]);

        return $this->detail($market);
    }

    public function validateReceipt(string $id, string $receipt): JsonResponse
    {
        $market = $this->market($id, 'paiement');
        $r = $market->receipts()->findOrFail($receipt);
        abort_if($r->isValidated(), 409, "L'encaissement est déjà validé.");
        $r->update(['validated_at' => now(), 'validated_by' => Auth::id()]);

        return $this->detail($market);
    }

    /** Annule la validation (correction) tant que le marché n'est pas clôturé. */
    public function unvalidateReceipt(string $id, string $receipt): JsonResponse
    {
        $market = $this->market($id, 'paiement');
        abort_if($market->closed_at, 409, 'Le marché est clôturé : rouvrez-le pour corriger un encaissement.');
        $market->receipts()->findOrFail($receipt)->update(['validated_at' => null, 'validated_by' => null]);

        return $this->detail($market);
    }

    public function destroyReceipt(string $id, string $receipt): JsonResponse
    {
        $market = $this->market($id, 'paiement');
        $r = $market->receipts()->findOrFail($receipt);
        abort_if($r->isValidated(), 409, "Annulez d'abord la validation de cet encaissement.");
        $r->delete();

        return $this->detail($market);
    }

    /** Rouvre un marché clôturé (correction d'un encaissement, retenue restituée…). */
    public function reopen(string $id): JsonResponse
    {
        $market = $this->market($id, 'paiement');
        abort_unless($market->closed_at, 409, "Le marché n'est pas clôturé.");
        $done = array_values(array_diff($market->completed_steps ?? [], ['paiement']));
        $market->completed_steps = $done;
        $market->current_step = MarketSteps::current($done);
        $market->status = MarketSteps::status($market->current_step);
        $market->closed_at = null;
        $market->save();

        return $this->detail($market);
    }

    private function market(string $id, string $step): Market
    {
        abort_unless($this->current->isAdmin(), 403, "Cette étape est réservée à l'administrateur.");
        $market = Market::with(['lots.items', 'deliveries.lines', 'receipts'])->findOrFail($id);
        abort_unless(MarketSteps::accessible($market, $step), 409, "Terminez d'abord les étapes précédentes.");

        return $market;
    }

    private function detail(Market $market, array $extra = []): JsonResponse
    {
        return response()->json(app(MarketPresenter::class)->detail($market->fresh(MarketPresenter::DETAIL_WITH)) + $extra);
    }
}

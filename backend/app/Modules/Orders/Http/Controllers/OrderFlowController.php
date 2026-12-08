<?php

namespace App\Modules\Orders\Http\Controllers;

use App\Modules\Core\Support\CurrentStructure;
use App\Modules\Documents\Services\DocumentNumbers;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\OrderReceipt;
use App\Modules\Orders\Services\OrderDocuments;
use App\Modules\Orders\Services\OrderPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Parcours d'une commande privée : proforma, confirmation, livraisons, facture, encaissements,
 * annulation ; et ses documents.
 */
class OrderFlowController extends Controller
{
    public function __construct(private CurrentStructure $current, private OrderPresenter $presenter, private DocumentNumbers $numbers) {}

    /** 1. Proforma (devis) : numéro attribué une fois, même suite que les marchés publics. */
    public function proforma(string $id): JsonResponse
    {
        $order = $this->order($id);
        if ($order->lines->isEmpty()) {
            throw ValidationException::withMessages(['lines' => 'Ajoutez au moins un produit à la commande.']);
        }
        if (! $order->proforma_number) {
            $order->fill(['proforma_number' => $this->numbers->next('proforma'), 'proforma_date' => now()->toDateString()]);
        }

        return $this->save($order);
    }

    /** 2. Confirmation de la commande par le client (date, n° de bon de commande, bon joint). */
    public function confirm(Request $request, string $id): JsonResponse
    {
        $order = $this->order($id);
        if ($order->lines->isEmpty()) {
            throw ValidationException::withMessages(['lines' => 'Ajoutez au moins un produit à la commande.']);
        }
        $data = $request->validate([
            'confirmed_on' => ['required', 'date', 'before_or_equal:today'],
            'client_reference' => ['nullable', 'string', 'max:255'],
            'confirmation_file_id' => ['nullable', Rule::exists('files', 'id')->where('structure_id', $this->current->id())],
        ], ['confirmed_on.before_or_equal' => 'La date de confirmation ne peut pas être dans le futur.'],
            ['confirmed_on' => 'date de confirmation', 'client_reference' => 'bon de commande', 'confirmation_file_id' => 'bon de commande joint']);
        $order->fill($data);

        return $this->save($order);
    }

    public function unconfirm(string $id): JsonResponse
    {
        $order = $this->order($id);
        abort_if($order->deliveries->isNotEmpty(), 409, 'La commande a déjà des livraisons.');
        $order->fill(['confirmed_on' => null]);

        return $this->save($order);
    }

    /** 3. Livraison (partielle possible) et bordereau numéroté. */
    public function storeDelivery(Request $request, string $id): JsonResponse
    {
        $order = $this->order($id);
        abort_unless($order->confirmed_on, 409, "Confirmez d'abord la commande.");
        abort_if($order->invoice_number, 409, 'La commande est facturée.');
        $lines = $order->lines->keyBy('id');
        $data = $request->validate([
            'delivered_on' => ['required', 'date'],
            'place' => ['nullable', 'string', 'max:255'],
            'receiver' => ['nullable', 'string', 'max:255'],
            'lines' => ['required', 'array'],
            'lines.*.item_id' => ['required', Rule::in($lines->keys()->all())],
            'lines.*.quantity' => ['required', 'numeric', 'min:0', 'max:999999999'],
        ], [], ['delivered_on' => 'date de livraison', 'place' => 'lieu', 'receiver' => 'réceptionnaire', 'lines' => 'quantités livrées']);

        $done = $order->deliveredQuantities();
        $errors = [];
        foreach ($data['lines'] as $k => $row) {
            $line = $lines[$row['item_id']];
            $left = round($line->quantity - ($done[$line->id] ?? 0), 3);
            if ($row['quantity'] > $left) {
                $errors["lines.{$k}.quantity"] = "« {$line->designation} » : il reste ".rtrim(rtrim(number_format($left, 3, ',', ' '), '0'), ',').' à livrer.';
            }
        }
        $rows = collect($data['lines'])->filter(fn ($r) => $r['quantity'] > 0);
        if ($rows->isEmpty()) {
            $errors['lines'] = 'Saisissez au moins une quantité livrée.';
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        $delivery = DB::transaction(function () use ($order, $data, $rows) {
            $delivery = $order->deliveries()->create([
                'number' => $this->numbers->next('delivery'), 'delivered_on' => $data['delivered_on'],
                'place' => $data['place'] ?? null, 'receiver' => $data['receiver'] ?? null, 'created_by' => Auth::id(),
            ]);
            $delivery->lines()->createMany($rows->map(fn ($r) => ['order_line_id' => $r['item_id'], 'quantity' => $r['quantity']])->values()->all());

            return $delivery;
        });

        return $this->save($order, ['delivery_id' => $delivery->id]);
    }

    public function updateDelivery(Request $request, string $id, string $delivery): JsonResponse
    {
        $order = $this->order($id);
        $order->deliveries()->findOrFail($delivery)->update($request->validate([
            'signed_file_id' => ['nullable', Rule::exists('files', 'id')->where('structure_id', $this->current->id())],
            'place' => ['sometimes', 'nullable', 'string', 'max:255'],
            'receiver' => ['sometimes', 'nullable', 'string', 'max:255'],
        ], [], ['signed_file_id' => 'bordereau signé']));

        return $this->save($order);
    }

    public function destroyDelivery(string $id, string $delivery): JsonResponse
    {
        $order = $this->order($id);
        abort_if($order->invoice_number, 409, 'La commande est facturée : les livraisons ne peuvent plus changer.');
        $order->deliveries()->findOrFail($delivery)->delete();

        return $this->save($order);
    }

    /** 4. Facture : après au moins une livraison ; même contenu que la proforma, numérotation propre. */
    public function invoice(string $id): JsonResponse
    {
        $order = $this->order($id);
        if ($order->deliveries->isEmpty()) {
            throw ValidationException::withMessages(['invoice' => 'Livrez d’abord la commande.']);
        }
        if (! $order->invoice_number) {
            $order->fill(['invoice_number' => $this->numbers->next('invoice'), 'invoice_date' => now()->toDateString()]);
            if (! $order->proforma_number) {
                $order->fill(['proforma_number' => $this->numbers->next('proforma'), 'proforma_date' => $order->ordered_on]);
            }
        }

        return $this->save($order);
    }

    /** 5. Encaissements (partiels possibles) : saisis par tous, comptés après validation de l'administrateur. */
    public function storeReceipt(Request $request, string $id): JsonResponse
    {
        $order = $this->order($id);
        abort_unless($order->invoice_number, 409, "Émettez d'abord la facture.");
        $data = $request->validate([
            'received_on' => ['required', 'date'],
            'amount' => ['required', 'integer', 'min:1', 'max:999999999999'],
            'mode' => ['required', Rule::in(OrderReceipt::MODES)],
            'reference' => ['nullable', 'string', 'max:255'],
            'file_id' => ['nullable', Rule::exists('files', 'id')->where('structure_id', $this->current->id())],
        ], [], ['received_on' => 'date', 'amount' => 'montant', 'mode' => 'mode de paiement', 'reference' => 'référence', 'file_id' => 'justificatif']);
        $order->receipts()->create($data + ['created_by' => Auth::id()]);

        return $this->save($order);
    }

    public function validateReceipt(string $id, string $receipt): JsonResponse
    {
        abort_unless($this->current->isAdmin(), 403, "Seul l'administrateur valide un encaissement.");
        $order = $this->order($id);
        $r = $order->receipts()->findOrFail($receipt);
        abort_if($r->isValidated(), 409, "L'encaissement est déjà validé.");
        $r->update(['validated_at' => now(), 'validated_by' => Auth::id()]);

        return $this->save($order);
    }

    public function unvalidateReceipt(string $id, string $receipt): JsonResponse
    {
        abort_unless($this->current->isAdmin(), 403, "Seul l'administrateur annule une validation.");
        $order = $this->order($id);
        $order->receipts()->findOrFail($receipt)->update(['validated_at' => null, 'validated_by' => null]);

        return $this->save($order);
    }

    public function destroyReceipt(string $id, string $receipt): JsonResponse
    {
        $order = $this->order($id);
        $r = $order->receipts()->findOrFail($receipt);
        abort_if($r->isValidated(), 409, "Annulez d'abord la validation de cet encaissement.");
        $r->delete();

        return $this->save($order);
    }

    /** Annulation (motif), tant qu'aucun encaissement n'est validé ; réouverture possible. */
    public function cancel(Request $request, string $id): JsonResponse
    {
        $order = $this->order($id, false);
        abort_if($order->receipts->contains->isValidated(), 409, 'Des encaissements sont validés : la commande ne peut pas être annulée.');
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:500']], [], ['reason' => 'motif']);
        $order->fill(['cancelled_at' => now(), 'cancel_reason' => $data['reason'] ?? null]);

        return $this->save($order);
    }

    public function reopen(string $id): JsonResponse
    {
        $order = $this->order($id, false);
        $order->fill(['cancelled_at' => null, 'cancel_reason' => null]);

        return $this->save($order);
    }

    /** Documents de la commande, au format de l'onglet Documents des marchés. */
    public function documents(string $id): JsonResponse
    {
        $order = Order::with('deliveries:id,order_id,number,delivered_on')->findOrFail($id);

        return response()->json([
            'documents' => collect(OrderDocuments::DOCUMENTS)->map(fn ($d, $type) => ['type' => $type, 'title' => $d['title'], 'step' => $d['step'],
                'kind' => $d['kind'], 'scope' => $d['scope'], 'saved' => []])->values(),
            'lots' => [], 'staff' => [], 'technical_pieces' => [],
            'deliveries' => $order->deliveries->map(fn ($d) => ['id' => $d->id, 'number' => $d->number, 'delivered_on' => $d->delivered_on->toDateString()])->values(),
            'invoice_number' => $order->invoice_number,
            'proforma_number' => $order->proforma_number,
        ]);
    }

    public function document(Request $request, string $id, string $type, OrderDocuments $docs): JsonResponse
    {
        $request->validate(['delivery' => ['nullable', 'integer']]);
        $order = Order::findOrFail($id);
        $s = $this->current->get();

        return response()->json($docs->render($order, $type, $request->integer('delivery') ?: null) + [
            'type' => $type,
            'market' => ['id' => $order->id, 'title' => $order->label()],
            'templates' => [],
            'sign' => [
                'company' => $s->acronym ?: $s->name,
                'title' => $s->signatory_title ?: 'Le Directeur Général',
                'name' => $s->signatory_name,
                'place' => $docs->place(),
                'date' => now()->format('d/m/Y'),
            ],
        ]);
    }

    private function order(string $id, bool $activeOnly = true): Order
    {
        $order = Order::with(['lines', 'deliveries.lines', 'receipts', 'client'])->findOrFail($id);
        abort_if($activeOnly && $order->cancelled_at, 409, 'La commande est annulée.');

        return $order;
    }

    private function save(Order $order, array $extra = []): JsonResponse
    {
        $order->refreshStatus();
        $order->save();

        return response()->json($this->presenter->detail($order->fresh(OrderPresenter::DETAIL_WITH)) + $extra);
    }
}

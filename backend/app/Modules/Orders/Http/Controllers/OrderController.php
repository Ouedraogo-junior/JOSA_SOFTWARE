<?php

namespace App\Modules\Orders\Http\Controllers;

use App\Modules\Core\Support\CurrentStructure;
use App\Modules\Expenses\Models\Expense;
use App\Modules\Expenses\Services\ExpenseRecorder;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Services\OrderPresenter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Marchés privés : liste, création, modification de la commande (client, lignes, remise, commande extérieure). */
class OrderController extends Controller
{
    public function __construct(private CurrentStructure $current, private OrderPresenter $presenter, private ExpenseRecorder $recorder) {}

    public function index(Request $request): JsonResponse
    {
        $query = Order::with(OrderPresenter::LIST_WITH)->orderByDesc('ordered_on')->orderByDesc('id');
        if ($q = trim((string) $request->query('q'))) {
            $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $q).'%';
            $query->where(fn (Builder $w) => $w->where('proforma_number', 'like', $like)->orWhere('invoice_number', 'like', $like)
                ->orWhere('client_reference', 'like', $like)
                ->orWhereHas('client', fn (Builder $c) => $c->where('name', 'like', $like))
                ->orWhereHas('lines', fn (Builder $l) => $l->where('designation', 'like', $like)));
        }
        if ($status = $request->query('status')) {
            $query->whereIn('status', explode(',', $status));
        }
        if ($from = $request->query('from')) {
            $query->whereDate('ordered_on', '>=', $from);
        }
        if ($to = $request->query('to')) {
            $query->whereDate('ordered_on', '<=', $to);
        }
        $perPage = min(max((int) $request->query('per_page', 50), 1), 200);
        $page = $query->paginate($perPage);

        return response()->json([
            'data' => collect($page->items())->map(fn (Order $o) => $this->presenter->summary($o))->values(),
            'meta' => ['total' => $page->total(), 'page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'can_write' => true],
        ]);
    }

    /** Statuts et nombre de commandes (puces de filtre). */
    public function statuses(): JsonResponse
    {
        $counts = Order::query()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');

        return response()->json(collect(Order::STATUSES)->map(fn ($label, $key) => ['key' => $key, 'label' => $label, 'count' => (int) ($counts[$key] ?? 0)])->values());
    }

    public function show(string $id): JsonResponse
    {
        return $this->detail(Order::findOrFail($id));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request, null);
        $order = DB::transaction(function () use ($data) {
            $order = Order::create(collect($data)->except('lines')->all() + ['created_by' => Auth::id()]);
            $this->syncLines($order, $data['lines'] ?? []);
            $this->afterSave($order);

            return $order;
        });

        return $this->detail($order, 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $order = Order::with(['lines', 'deliveries'])->findOrFail($id);
        abort_if($order->cancelled_at, 409, 'La commande est annulée.');
        $data = $this->validated($request, $order);
        if (array_key_exists('lines', $data) && $order->linesLocked()) {
            throw ValidationException::withMessages(['lines' => 'La commande est livrée ou facturée : ses lignes ne peuvent plus changer.']);
        }
        if ($order->invoice_number && collect(['discount_type', 'discount_value', 'amounts_mode'])->some(fn ($k) => array_key_exists($k, $data) && $data[$k] != $order->{$k})) {
            throw ValidationException::withMessages(['discount_value' => 'La facture est émise : la remise et le mode ne peuvent plus changer.']);
        }

        DB::transaction(function () use ($order, $data) {
            $order->fill(collect($data)->except('lines')->all())->save();
            if (array_key_exists('lines', $data)) {
                $this->syncLines($order, $data['lines']);
            }
            $this->afterSave($order);
        });

        return $this->detail($order);
    }

    public function destroy(string $id): JsonResponse
    {
        abort_unless($this->current->isAdmin(), 403, "Seul l'administrateur supprime une commande.");
        $order = Order::with('receipts')->findOrFail($id);
        abort_if($order->receipts->contains->isValidated(), 409, 'Des encaissements sont validés : annulez la commande plutôt que de la supprimer.');
        DB::transaction(function () use ($order) {
            $this->recorder->detach($order);
            Expense::where('subject_type', $order->getMorphClass())->where('subject_id', $order->id)->update(['subject_type' => null, 'subject_id' => null]);
            $order->delete();
        });

        return response()->json(['message' => 'Commande supprimée.']);
    }

    private function validated(Request $request, ?Order $order): array
    {
        $sid = $this->current->id();
        $text = ['nullable', 'string', 'max:255'];
        $money = ['nullable', 'integer', 'min:0', 'max:999999999999'];
        $creating = $order === null;

        $data = $request->validate([
            'client_id' => [$creating ? 'required' : 'sometimes', Rule::exists('clients', 'id')->where('structure_id', $sid)],
            'order_type' => ['sometimes', Rule::in(['locale', 'exterieure'])],
            'ordered_on' => [$creating ? 'required' : 'sometimes', 'date'],
            'client_reference' => ['sometimes', 'nullable', 'string', 'max:255'],
            'amounts_mode' => ['sometimes', Rule::in(['HTVA', 'TTC'])],
            'discount_type' => ['sometimes', 'nullable', Rule::in(['percent', 'amount'])],
            'discount_value' => ['sometimes', 'nullable', 'numeric', 'min:0', $request->input('discount_type') === 'percent' ? 'max:100' : 'max:999999999999'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'external' => ['sometimes', 'nullable', 'array'],
            'external.supplier.name' => $text, 'external.supplier.country' => $text, 'external.supplier.proforma' => $text,
            'external.supplier.currency' => ['nullable', 'string', 'max:10'], 'external.supplier.currency_amount' => ['nullable', 'numeric', 'min:0'],
            'external.supplier.amount' => $money, 'external.supplier.lead_time' => $text,
            'external.transport.mode' => $text, 'external.transport.forwarder' => $text, 'external.transport.amount' => $money,
            'external.transport.shipped_on' => ['nullable', 'date'], 'external.transport.eta' => ['nullable', 'date'],
            'external.customs.declarant' => $text, 'external.customs.amount' => $money, 'external.customs.cleared_on' => ['nullable', 'date'],
            'external.customs.documents' => $text,
            'external.delivery.place' => $text, 'external.delivery.arrived_on' => ['nullable', 'date'], 'external.delivery.condition' => $text,
            'lines' => ['sometimes', 'array', 'max:300'],
            'lines.*.id' => ['nullable', 'integer'],
            'lines.*.product_id' => ['nullable', Rule::exists('products', 'id')->where('structure_id', $sid)],
            'lines.*.designation' => ['required', 'string', 'max:255'],
            'lines.*.brand' => ['nullable', 'string', 'max:120'],
            'lines.*.unit' => ['nullable', 'string', 'max:120'],
            'lines.*.delivery_time' => ['nullable', 'string', 'max:150'],
            'lines.*.quantity' => ['required', 'numeric', 'gt:0', 'max:999999999'],
            'lines.*.unit_price' => ['required', 'integer', 'min:0', 'max:999999999999'],
        ], [
            'discount_value.max' => 'Une remise en pourcentage ne dépasse pas 100 %.',
            'lines.*.quantity.gt' => 'La quantité doit être supérieure à 0.',
        ], [
            'client_id' => 'client', 'order_type' => 'type de commande', 'ordered_on' => 'date de commande', 'client_reference' => 'bon de commande du client',
            'amounts_mode' => 'montants', 'discount_type' => 'type de remise', 'discount_value' => 'remise', 'lines' => 'produits',
            'lines.*.designation' => 'désignation', 'lines.*.quantity' => 'quantité', 'lines.*.unit_price' => 'prix unitaire',
        ]);

        if (array_key_exists('discount_type', $data) && ! $data['discount_type']) {
            $data['discount_value'] = null;
        }
        if (array_key_exists('external', $data)) {
            $data['external'] = collect(['supplier', 'transport', 'customs', 'delivery'])
                ->mapWithKeys(fn ($k) => [$k => array_filter($data['external'][$k] ?? [], fn ($v) => $v !== null && $v !== '')])->all();
        }

        return $data;
    }

    /** Lignes : mises à jour par id, ajoutées, retirées ; dans l'ordre reçu. */
    private function syncLines(Order $order, array $rows): void
    {
        $existing = $order->lines()->get()->keyBy('id');
        $keep = [];
        foreach (array_values($rows) as $i => $row) {
            $attributes = collect($row)->only(['product_id', 'designation', 'brand', 'unit', 'delivery_time', 'quantity', 'unit_price'])->all() + ['position' => $i + 1];
            if (! empty($row['id']) && $existing->has($row['id'])) {
                $existing[$row['id']]->update($attributes);
                $keep[] = (int) $row['id'];
            } else {
                $keep[] = $order->lines()->create($attributes)->id;
            }
        }
        $order->lines()->whereNotIn('id', $keep ?: [0])->delete();
        $order->unsetRelation('lines');
    }

    /** Coûts de la commande extérieure (dépenses à valider) et statut. */
    private function afterSave(Order $order): void
    {
        $order->loadMissing('client:id,name');
        $who = $order->client->name;
        $ext = $order->order_type === 'exterieure' ? ($order->external ?? []) : [];
        $today = now()->toDateString();
        $supplier = $ext['supplier'] ?? [];
        $this->recorder->syncFor($order, 'marchandises', [
            'label' => 'Achat des produits à l’extérieur'.(! empty($supplier['name']) ? ' — '.$supplier['name'] : '').' (commande '.$who.')',
            'amount' => (int) ($supplier['amount'] ?? 0), 'spent_on' => $today, 'beneficiary' => $supplier['name'] ?? null, 'subject' => $order,
        ]);
        $transport = $ext['transport'] ?? [];
        $this->recorder->syncFor($order, 'transport', [
            'label' => 'Transport international'.(! empty($transport['mode']) ? ' ('.$transport['mode'].')' : '').' — commande '.$who,
            'amount' => (int) ($transport['amount'] ?? 0), 'spent_on' => $transport['shipped_on'] ?? $today, 'beneficiary' => $transport['forwarder'] ?? null, 'subject' => $order,
        ]);
        $customs = $ext['customs'] ?? [];
        $this->recorder->syncFor($order, 'douane', [
            'label' => 'Droits et taxes de douane — commande '.$who,
            'amount' => (int) ($customs['amount'] ?? 0), 'spent_on' => $customs['cleared_on'] ?? $today,
            'beneficiary' => $customs['declarant'] ?? 'Direction Générale des Douanes', 'subject' => $order,
        ]);
        $order->refreshStatus();
        $order->save();
    }

    private function detail(Order $order, int $status = 200): JsonResponse
    {
        return response()->json($this->presenter->detail($order->fresh(OrderPresenter::DETAIL_WITH)), $status);
    }
}

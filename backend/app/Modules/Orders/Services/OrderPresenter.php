<?php

namespace App\Modules\Orders\Services;

use App\Modules\Core\Support\CurrentStructure;
use App\Modules\Expenses\Models\Expense;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\OrderLine;

/** Ce que l'API renvoie pour une commande : version courte (liste) ou complète (fiche). */
class OrderPresenter
{
    public const LIST_WITH = ['client:id,name,contact_name', 'lines', 'receipts'];

    public const DETAIL_WITH = ['client', 'lines', 'deliveries.lines', 'deliveries.signedFile', 'receipts.file', 'receipts.validator:id,name', 'confirmationFile'];

    public function __construct(private CurrentStructure $current) {}

    public function summary(Order $o): array
    {
        return [
            'id' => $o->id,
            'client' => $o->client?->only(['id', 'name', 'contact_name']),
            'order_type' => $o->order_type,
            'ordered_on' => $o->ordered_on->toDateString(),
            'status' => $o->status,
            'status_label' => Order::STATUSES[$o->status] ?? $o->status,
            'products' => $o->lines->pluck('designation')->values(),
            'amounts_mode' => $o->amounts_mode,
            'total' => $o->amounts()['total'],
            'proforma_number' => $o->proforma_number,
            'invoice_number' => $o->invoice_number,
            'remaining' => $o->settlement()['remaining'],
        ];
    }

    public function detail(Order $o): array
    {
        $isAdmin = $this->current->isAdmin();
        $delivered = $o->deliveredQuantities();

        return array_merge($this->summary($o), [
            'client' => $o->client?->only(['id', 'type', 'name', 'contact_name', 'phone', 'email', 'address', 'ifu', 'rccm']),
            'client_id' => $o->client_id,
            'client_reference' => $o->client_reference,
            'discount_type' => $o->discount_type,
            'discount_value' => $o->discount_value,
            'notes' => $o->notes,
            'external' => $o->external ?: new \stdClass,
            'lines' => $o->lines->map(fn (OrderLine $l) => $l->only(['id', 'product_id', 'position', 'designation', 'brand', 'unit', 'delivery_time', 'quantity', 'unit_price'])
                + ['total' => $l->total(), 'delivered_quantity' => $delivered[$l->id] ?? 0])->values(),
            'amounts' => $o->amounts(),
            'lines_locked' => $o->linesLocked(),
            'proforma_date' => $o->proforma_date?->toDateString(),
            'confirmed_on' => $o->confirmed_on?->toDateString(),
            'confirmation_file_id' => $o->confirmation_file_id,
            'confirmation_file' => $o->confirmationFile,
            'deliveries' => $o->deliveries->map(fn ($d) => [
                'id' => $d->id, 'number' => $d->number, 'delivered_on' => $d->delivered_on->toDateString(), 'place' => $d->place,
                'receiver' => $d->receiver, 'signed_file_id' => $d->signed_file_id, 'signed_file' => $d->signedFile,
                'lines' => $d->lines->map(fn ($l) => ['item_id' => $l->order_line_id, 'quantity' => $l->quantity])->values(),
            ])->values(),
            'fully_delivered' => $o->fullyDelivered(),
            'invoice_date' => $o->invoice_date?->toDateString(),
            'settlement' => $o->settlement(),
            'receipts' => $o->receipts->map(fn ($r) => $r->only(['id', 'amount', 'mode', 'reference', 'file_id']) + [
                'kind' => 'paiement', 'received_on' => $r->received_on->toDateString(), 'file' => $r->file,
                'validated_at' => $r->validated_at?->toIso8601String(), 'validated_by' => $r->validator?->name,
            ])->values(),
            'margin' => $isAdmin ? $o->margin() : null,
            'auto_expenses' => Expense::with('category:id,code')
                ->where('source_type', $o->getMorphClass())->where('source_id', $o->id)->where('is_auto', true)
                ->get(['id', 'expense_category_id', 'amount', 'status'])
                ->mapWithKeys(fn (Expense $e) => [$e->category->code => ['id' => $e->id, 'amount' => $e->amount, 'status' => $e->status]])
                ->all() ?: new \stdClass,
            'cancelled_at' => $o->cancelled_at?->toIso8601String(),
            'cancel_reason' => $o->cancel_reason,
            'can_delete' => $isAdmin,
            'is_admin' => $isAdmin,
        ]);
    }
}

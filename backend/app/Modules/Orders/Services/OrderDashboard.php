<?php

namespace App\Modules\Orders\Services;

use App\Modules\Catalog\Models\Client;
use App\Modules\Core\Support\Search;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\OrderReceipt;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/** Partie « marchés privés » du tableau de bord et de la recherche globale. */
class OrderDashboard
{
    /** @param  array{from: ?Carbon, to: Carbon}  $range */
    public function section(array $range): array
    {
        $counts = Order::query()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
        $period = Order::query()
            ->when($range['from'], fn ($q) => $q->whereDate('ordered_on', '>=', $range['from']))
            ->whereDate('ordered_on', '<=', $range['to']);

        return [
            'in_progress' => (int) (($counts['devis'] ?? 0) + ($counts['commandee'] ?? 0) + ($counts['livree'] ?? 0)),
            'to_deliver' => (int) ($counts['commandee'] ?? 0),
            'unpaid_invoices' => (int) ($counts['facturee'] ?? 0),
            'paid_in_period' => (clone $period)->where('status', 'payee')->count(),
            'orders_in_period' => (clone $period)->where('status', '!=', 'annulee')->count(),
            'pending_receipts' => OrderReceipt::whereHas('order')->whereNull('validated_at')->count(),
            'recent' => Order::with('client:id,name')->where('status', '!=', 'annulee')->orderByDesc('ordered_on')->orderByDesc('id')->limit(5)->get()
                ->map(fn (Order $o) => [
                    'id' => $o->id, 'client' => $o->client->name, 'order_type' => $o->order_type, 'ordered_on' => $o->ordered_on->toDateString(),
                    'status' => $o->status, 'status_label' => Order::STATUSES[$o->status],
                ])->values(),
        ];
    }

    public function search(string $q): array
    {
        $like = Search::like($q);
        $orders = Order::with('client:id,name')
            ->where(fn (Builder $w) => $w->where('proforma_number', 'like', $like)->orWhere('invoice_number', 'like', $like)
                ->orWhere('client_reference', 'like', $like)->orWhereHas('client', fn (Builder $c) => $c->where('name', 'like', $like)))
            ->orderByDesc('id')->limit(5)->get()
            ->map(fn (Order $o) => [
                'type' => 'Commande privée', 'icon' => 'cart', 'label' => $o->label(),
                'sub' => Order::STATUSES[$o->status].' · '.$o->ordered_on->format('d/m/Y'), 'link' => "/prives/{$o->id}",
            ]);
        $clients = Client::where('name', 'like', $like)->orWhere('contact_name', 'like', $like)->orderBy('name')->limit(3)->get()
            ->map(fn (Client $c) => [
                'type' => 'Client', 'icon' => 'user', 'label' => $c->name, 'sub' => $c->contact_name ?: $c->phone,
                'link' => '/prives?q='.rawurlencode($c->name),
            ]);

        return [...$orders, ...$clients];
    }
}

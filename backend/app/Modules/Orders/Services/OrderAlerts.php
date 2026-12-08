<?php

namespace App\Modules\Orders\Services;

use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\OrderReceipt;
use App\Modules\Settings\Services\SettingsService;
use Illuminate\Support\Carbon;

/** Alertes de la cloche pour les commandes privées : encaissement à valider, facture impayée. */
class OrderAlerts
{
    public function __construct(private SettingsService $settings) {}

    public function all(): array
    {
        return [...$this->receiptsToValidate(), ...$this->latePayments()];
    }

    private function receiptsToValidate(): array
    {
        if (! $this->settings->get('alerts.validation_on')) {
            return [];
        }

        return OrderReceipt::with('order.client:id,name')->whereHas('order')->whereNull('validated_at')->orderBy('received_on')->get()
            ->map(fn (OrderReceipt $r) => [
                'key' => "orders.receipt.{$r->id}",
                'icon' => 'wallet',
                'tone' => 'blue',
                'admin_only' => true,
                'title' => 'Encaissement à valider — '.$r->order->client->name,
                'subtitle' => number_format($r->amount, 0, ',', ' ').' FCFA · '.$r->mode.' du '.$r->received_on->format('d/m/Y'),
                'link' => "/prives/{$r->order_id}",
            ])->all();
    }

    private function latePayments(): array
    {
        if (! $this->settings->get('alerts.payment_on')) {
            return [];
        }
        $days = (int) $this->settings->get('alerts.payment_late_days');

        return Order::with(['client:id,name', 'lines', 'receipts'])
            ->whereNotNull('invoice_date')->whereNull('cancelled_at')->where('status', '!=', 'payee')
            ->whereDate('invoice_date', '<=', Carbon::today()->subDays($days))
            ->get()
            ->map(function (Order $o) {
                $remaining = $o->settlement()['remaining'];
                if ($remaining <= 0) {
                    return null;
                }

                return [
                    'key' => "orders.payment.{$o->id}",
                    'icon' => 'wallet',
                    'tone' => 'red',
                    'admin_only' => true,
                    'title' => 'Paiement attendu depuis '.(int) $o->invoice_date->diffInDays(Carbon::today()).' jours — '.$o->client->name,
                    'subtitle' => "Facture {$o->invoice_number} · reste ".number_format($remaining, 0, ',', ' ').' FCFA',
                    'link' => "/prives/{$o->id}",
                ];
            })->filter()->values()->all();
    }
}

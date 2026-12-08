<?php

namespace App\Modules\Orders;

use App\Modules\Core\Support\Alerts;
use App\Modules\Expenses\Support\ExpenseSubjects;
use App\Modules\ModuleServiceProvider;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Services\OrderAlerts;

/** Module Orders : marchés privés (commandes des clients). */
class OrdersServiceProvider extends ModuleServiceProvider
{
    protected function bootModule(): void
    {
        // « Marché concerné » des dépenses : les commandes en cours y sont proposées.
        $this->app->make(ExpenseSubjects::class)->register(
            'order',
            Order::class,
            fn (Order $o) => $o->label(),
            fn () => Order::with('client:id,name')->whereNotIn('status', ['payee', 'annulee'])->orderByDesc('id')->limit(200)->get(),
        );
        $this->app->make(Alerts::class)->register(fn () => app(OrderAlerts::class)->all());
    }
}

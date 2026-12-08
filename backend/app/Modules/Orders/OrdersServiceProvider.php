<?php

namespace App\Modules\Orders;

use App\Modules\Core\Support\Alerts;
use App\Modules\Core\Support\Dashboard;
use App\Modules\Core\Support\Search;
use App\Modules\Expenses\Support\ExpenseSubjects;
use App\Modules\ModuleServiceProvider;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Services\OrderAlerts;
use App\Modules\Orders\Services\OrderDashboard;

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
        $this->app->make(Dashboard::class)->register('orders', fn (array $range) => app(OrderDashboard::class)->section($range));
        $this->app->make(Search::class)->register(fn (string $q) => app(OrderDashboard::class)->search($q));
    }
}

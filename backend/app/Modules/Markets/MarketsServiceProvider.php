<?php

namespace App\Modules\Markets;

use App\Modules\Core\Support\Alerts;
use App\Modules\Core\Support\Dashboard;
use App\Modules\Core\Support\Search;
use App\Modules\Expenses\Support\ExpenseSubjects;
use App\Modules\Markets\Models\Market;
use App\Modules\Markets\Models\MarketBond;
use App\Modules\Markets\Services\MarketAlerts;
use App\Modules\Markets\Services\MarketDashboard;
use App\Modules\ModuleServiceProvider;
use Illuminate\Database\Eloquent\Relations\Relation;

/** Module Markets : marchés publics, de la fiche jusqu'au paiement (11 étapes). */
class MarketsServiceProvider extends ModuleServiceProvider
{
    protected function bootModule(): void
    {
        // « Marché concerné » des dépenses.
        $this->app->make(ExpenseSubjects::class)->register(
            'market',
            Market::class,
            fn (Market $m) => $m->shortLabel(),
            fn () => Market::with('authority:id,name,acronym')->whereNotIn('status', ['perdu', 'cloture'])->orderByDesc('id')->limit(300)->get(),
        );
        // Source des dépenses automatiques de caution.
        Relation::morphMap(['market_bond' => MarketBond::class]);

        $this->app->make(Alerts::class)->register(fn () => app(MarketAlerts::class)->all());
        $this->app->make(Dashboard::class)->register('markets', fn (array $range) => app(MarketDashboard::class)->section($range));
        $this->app->make(Search::class)->register(fn (string $q) => app(MarketDashboard::class)->search($q));
    }
}

<?php

namespace App\Modules\Expenses;

use App\Modules\Core\Support\Alerts;
use App\Modules\Core\Support\CurrentStructure;
use App\Modules\Core\Support\Dashboard;
use App\Modules\Expenses\Models\Expense;
use App\Modules\Expenses\Support\ExpenseSubjects;
use App\Modules\ModuleServiceProvider;
use App\Modules\Settings\Services\SettingsService;
use Illuminate\Support\Facades\Auth;

/** Module Expenses : demandes de dépense, validation par l'administrateur, paiement. */
class ExpensesServiceProvider extends ModuleServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ExpenseSubjects::class);
    }

    protected function bootModule(): void
    {
        // Tableau de bord : demandes en attente (toutes pour l'administrateur, les siennes pour un agent).
        $this->app->make(Dashboard::class)->register('expenses', fn () => [
            'pending' => Expense::where('status', Expense::PENDING)
                ->when(! app(CurrentStructure::class)->isAdmin(), fn ($q) => $q->where('requested_by', Auth::id()))->count(),
            'approved_unpaid' => Expense::where('status', Expense::APPROVED)->count(),
        ]);
        $this->app->make(Alerts::class)->register(function (CurrentStructure $current) {
            if (! $current->isAdmin() || ! app(SettingsService::class)->get('alerts.validation_on')) {
                return [];
            }
            $pending = Expense::where('status', Expense::PENDING)->count();

            return $pending ? [[
                'key' => 'expenses.pending', 'icon' => 'wallet', 'tone' => 'blue', 'admin_only' => true,
                'title' => $pending > 1 ? "{$pending} dépenses en attente de validation" : '1 dépense en attente de validation',
                'subtitle' => 'Dépenses', 'link' => '/depenses/validation',
            ]] : [];
        });
    }
}

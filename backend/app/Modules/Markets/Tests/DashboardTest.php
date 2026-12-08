<?php

namespace App\Modules\Markets\Tests;

use App\Modules\Catalog\Models\Client;
use App\Modules\Catalog\Models\ContractingAuthority;
use App\Modules\Core\Models\Structure;
use App\Modules\Core\Models\User;
use App\Modules\Core\Support\Role;
use App\Modules\Core\Tests\Concerns\ActsInStructure;
use App\Modules\Markets\Models\Market;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Tableau de bord (sans montants), recherche globale, périodes des listes. */
class DashboardTest extends TestCase
{
    use ActsInStructure, RefreshDatabase;

    private Structure $josa;

    private User $admin;

    private User $agent;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-09 10:00:00');
        $this->josa = Structure::factory()->create();
        $this->admin = $this->memberOf($this->josa, Role::Admin);
        $this->agent = $this->memberOf($this->josa, Role::Agent);
        $this->within($this->josa, function () {
            $a = ContractingAuthority::create(['name' => 'Centre Hospitalier Régional de Dori', 'acronym' => 'CHR-DR'])->id;
            $make = fn (string $title, string $status, string $step, ?string $deposit, array $extra = []) => Market::create([
                'title' => $title, 'contracting_authority_id' => $a, 'status' => $status, 'current_step' => $step, 'deposit_deadline' => $deposit,
            ] + $extra);
            $make('Mobilier de bureau', 'preparation', 'financiere', '2026-12-14 09:00');
            $make('Consommables', 'soumis', 'soumission', '2026-11-20 09:00');
            $make('Gants et compresses', 'perdu', 'resultat', '2026-06-10 09:00', ['submitted_at' => '2026-06-10 08:00']);
            $make('Lits médicaux', 'en_execution', 'execution', '2026-05-01 09:00', ['submitted_at' => '2026-05-01 08:00',
                'completed_steps' => ['achat', 'caution', 'financiere', 'technique', 'soumission', 'resultat', 'contrat', 'enregistrement', 'financement'],
                'service_order_on' => '2026-10-01', 'execution_days' => 30]);
            $make('Ancien marché', 'cloture', 'paiement', '2025-03-01 09:00', ['submitted_at' => '2025-03-01 08:00']);
            Client::create(['name' => 'Hôtel Silmandé', 'type' => 'entreprise', 'ifu' => '1', 'rccm' => '1']);
        });
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_indicateurs_par_periode_sans_montants(): void
    {
        $d = $this->actingIn($this->josa, $this->agent)->getJson('/api/dashboard')->assertOk()
            ->assertJsonPath('period.key', 'annee')->json('sections.markets');
        $this->assertSame([1, 1, 1, 1, 1, 50], [$d['preparation'], $d['submitted'], $d['in_execution'], $d['late'], $d['won'], $d['success_rate']]);
        $this->assertSame(1, $d['lost']);
        // Repère du marché en retard ; aucun montant dans la liste.
        $late = collect($d['current'])->firstWhere('title', 'Lits médicaux');
        $this->assertSame(['tone' => 'red', 'text' => 'Retard 39 j'], $late['flag']);
        $this->assertArrayNotHasKey('offer_amount', $late);

        $all = $this->getJson('/api/dashboard?period=tout')->json('sections.markets');
        $this->assertSame([2, 1, 67], [$all['won'], $all['lost'], $all['success_rate']]);
        $this->getJson('/api/dashboard?period=semaine')->assertUnprocessable();
    }

    public function test_recherche_globale_et_periodes_des_listes(): void
    {
        $this->actingIn($this->josa, $this->agent);
        $hits = collect($this->getJson('/api/search?q=dori')->assertOk()->json('data'));
        $this->assertSame(5, $hits->where('type', 'Marché public')->count());
        $this->assertSame('Client', $this->getJson('/api/search?q=silman')->json('data.0.type'));
        $this->getJson('/api/search?q=d')->assertOk()->assertJsonCount(0, 'data');

        $this->getJson('/api/markets?from=2026-01-01&to=2026-12-31')->assertOk()->assertJsonPath('meta.total', 4);
        $this->getJson('/api/markets?from=2026-12-01')->assertOk()->assertJsonPath('meta.total', 1);
    }

    public function test_isolation_entre_structures(): void
    {
        // Un encaissement en attente de JOSA ne doit ni apparaître ni compter ailleurs.
        $this->within($this->josa, fn () => Market::where('title', 'Lits médicaux')->first()->receipts()->create([
            'kind' => 'paiement', 'received_on' => '2026-12-01', 'amount' => 1000, 'mode' => 'Virement',
        ]));
        $this->actingIn($this->josa, $this->admin)->getJson('/api/dashboard')->assertJsonPath('sections.markets.pending_receipts', 1);
        $other = Structure::factory()->create();
        $titles = collect($this->actingIn($other)->getJson('/api/alerts')->assertOk()->json('data'))->pluck('title')->implode(' | ');
        $this->assertStringNotContainsString('Encaissement', $titles);

        $this->getJson('/api/dashboard')->assertOk()
            ->assertJsonPath('sections.markets.pending_receipts', 0)->assertJsonPath('sections.markets.preparation', 0)->assertJsonPath('sections.orders.in_progress', 0);
        $this->getJson('/api/search?q=dori')->assertOk()->assertJsonCount(0, 'data');
    }
}

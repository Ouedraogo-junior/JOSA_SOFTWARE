<?php

namespace App\Modules\Expenses\Tests;

use App\Modules\Administrative\Models\CompanyAdminPiece;
use App\Modules\Core\Models\Structure;
use App\Modules\Core\Models\User;
use App\Modules\Core\Support\Role;
use App\Modules\Core\Tests\Concerns\ActsInStructure;
use App\Modules\Expenses\Models\Expense;
use App\Modules\Settings\Models\AdminPieceType;
use App\Modules\Settings\Models\ExpenseCategory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ExpenseTest extends TestCase
{
    use ActsInStructure, RefreshDatabase;

    private Structure $josa;

    private User $admin;

    private User $agent;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-02 10:00:00');
        $this->josa = Structure::factory()->create();
        $this->admin = $this->memberOf($this->josa, Role::Admin);
        $this->agent = $this->memberOf($this->josa, Role::Agent);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function category(string $code): int
    {
        return $this->within($this->josa, fn () => ExpenseCategory::where('code', $code)->value('id'));
    }

    private function request(array $override = []): array
    {
        return $this->actingIn($this->josa, $this->agent)->postJson('/api/expenses', $override + [
            'expense_category_id' => $this->category('transport'),
            'label' => 'Transport Ouagadougou – Dori',
            'beneficiary' => 'Transports Sahel Express',
            'amount' => 350000,
            'spent_on' => '2026-11-25',
        ])->assertCreated()->json();
    }

    public function test_un_agent_demande_une_depense_qui_attend_la_validation(): void
    {
        $e = $this->request();

        $this->assertSame('pending', $e['status']);
        $this->assertSame($this->agent->id, $e['requested_by']);
        $this->assertSame('Transport', $e['category']['name']);
        $this->assertNull($e['subject_type']);
        $this->assertTrue($e['can_edit']);
    }

    public function test_circuit_complet_approbation_puis_paiement(): void
    {
        $id = $this->request()['id'];

        $this->actingIn($this->josa, $this->admin)->postJson("/api/expenses/{$id}/pay", [
            'paid_on' => '2026-12-01', 'payment_method' => 'especes',
        ])->assertStatus(409);

        $this->postJson("/api/expenses/{$id}/approve")->assertOk()
            ->assertJsonPath('status', 'approved')
            ->assertJsonPath('validator.id', $this->admin->id);

        $this->postJson("/api/expenses/{$id}/pay", [
            'paid_on' => '2026-12-01', 'payment_method' => 'virement', 'payment_reference' => 'VIR 0045',
        ])->assertOk()
            ->assertJsonPath('status', 'paid')
            ->assertJsonPath('paid_on', '2026-12-01')
            ->assertJsonPath('can_edit', false)
            ->assertJsonPath('can_delete', false);

        $this->putJson("/api/expenses/{$id}", ['label' => 'x', 'amount' => 1, 'spent_on' => '2026-11-25',
            'expense_category_id' => $this->category('transport')])->assertForbidden();
        $this->deleteJson("/api/expenses/{$id}")->assertForbidden();
    }

    public function test_seul_l_administrateur_valide_et_paie(): void
    {
        $id = $this->request()['id'];

        $this->actingIn($this->josa, $this->agent);
        $this->postJson("/api/expenses/{$id}/approve")->assertForbidden();
        $this->postJson("/api/expenses/{$id}/reject", ['reason' => 'non'])->assertForbidden();
        $this->postJson("/api/expenses/{$id}/pay", ['paid_on' => '2026-12-01', 'payment_method' => 'especes'])->assertForbidden();
    }

    public function test_un_rejet_demande_un_motif_et_la_correction_renvoie_la_demande(): void
    {
        $id = $this->request()['id'];

        $this->actingIn($this->josa, $this->admin)->postJson("/api/expenses/{$id}/reject")->assertUnprocessable()
            ->assertJsonValidationErrors('reason');
        $this->postJson("/api/expenses/{$id}/reject", ['reason' => 'Montant supérieur au devis validé.'])
            ->assertOk()->assertJsonPath('status', 'rejected');

        $this->actingIn($this->josa, $this->agent)->putJson("/api/expenses/{$id}", [
            'expense_category_id' => $this->category('transport'), 'label' => 'Transport Ouagadougou – Dori',
            'amount' => 300000, 'spent_on' => '2026-11-25',
        ])->assertOk()
            ->assertJsonPath('status', 'pending')
            ->assertJsonPath('rejection_reason', null)
            ->assertJsonPath('amount', 300000);
    }

    public function test_un_agent_ne_touche_pas_aux_demandes_des_autres_ni_aux_demandes_approuvees(): void
    {
        $id = $this->request()['id'];
        $other = $this->memberOf($this->josa, Role::Agent);
        $payload = ['expense_category_id' => $this->category('transport'), 'label' => 'x', 'amount' => 1, 'spent_on' => '2026-11-25'];

        $this->actingIn($this->josa, $other)->putJson("/api/expenses/{$id}", $payload)->assertForbidden();
        $this->deleteJson("/api/expenses/{$id}")->assertForbidden();
        $this->getJson("/api/expenses/{$id}")->assertOk()->assertJsonPath('can_edit', false);

        $this->actingIn($this->josa, $this->admin)->postJson("/api/expenses/{$id}/approve")->assertOk();
        $this->actingIn($this->josa, $this->agent)->putJson("/api/expenses/{$id}", $payload)->assertForbidden();

        // L'administrateur peut encore corriger une dépense approuvée non payée.
        $this->actingIn($this->josa, $this->admin)->putJson("/api/expenses/{$id}", $payload)->assertOk()
            ->assertJsonPath('status', 'approved');
    }

    public function test_un_agent_supprime_sa_demande_en_attente(): void
    {
        $id = $this->request()['id'];
        $this->actingIn($this->josa, $this->agent)->deleteJson("/api/expenses/{$id}")->assertOk();
        $this->assertDatabaseMissing('expenses', ['id' => $id]);
    }

    public function test_validation_des_champs(): void
    {
        $this->actingIn($this->josa, $this->agent)->postJson('/api/expenses', [
            'amount' => 0, 'spent_on' => '2026-12-10',
        ])->assertUnprocessable()->assertJsonValidationErrors(['expense_category_id', 'label', 'amount', 'spent_on']);

        $this->postJson('/api/expenses', [
            'expense_category_id' => $this->category('transport'), 'label' => 'x', 'amount' => 10,
            'spent_on' => '2026-12-01', 'subject_type' => 'commande_inconnue', 'subject_id' => 1,
        ])->assertUnprocessable()->assertJsonValidationErrors('subject_type');
    }

    public function test_une_categorie_d_une_autre_structure_est_refusee(): void
    {
        $other = Structure::factory()->create();
        $foreign = $this->within($other, fn () => ExpenseCategory::where('code', 'transport')->value('id'));

        $this->actingIn($this->josa, $this->agent)->postJson('/api/expenses', [
            'expense_category_id' => $foreign, 'label' => 'x', 'amount' => 10, 'spent_on' => '2026-12-01',
        ])->assertUnprocessable()->assertJsonValidationErrors('expense_category_id');
    }

    public function test_les_depenses_restent_dans_leur_structure(): void
    {
        $this->request();
        $other = Structure::factory()->create();

        $this->actingIn($other)->getJson('/api/expenses')->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson('/api/expenses/summary')->assertJsonPath('total_count', 0);
    }

    public function test_filtres_et_resume(): void
    {
        $a = $this->request(['amount' => 100000, 'spent_on' => '2026-11-30'])['id'];
        $b = $this->request(['amount' => 50000, 'spent_on' => '2026-10-01'])['id'];
        $this->request(['amount' => 20000, 'spent_on' => '2026-11-29']);

        $this->actingIn($this->josa, $this->admin)->postJson("/api/expenses/{$a}/approve");
        $this->postJson("/api/expenses/{$b}/reject", ['reason' => 'Doublon']);

        $this->getJson('/api/expenses?status=pending')->assertJsonPath('meta.total', 1);
        $this->getJson('/api/expenses?status=pending,approved')->assertJsonPath('meta.total', 2);
        $this->getJson('/api/expenses?subject=general')->assertJsonPath('meta.total', 3);
        $this->getJson('/api/expenses?mine=1')->assertJsonPath('meta.total', 0);

        $this->getJson('/api/expenses/summary')->assertOk()
            ->assertJsonPath('statuses.pending.count', 1)
            ->assertJsonPath('statuses.pending.amount', 20000)
            ->assertJsonPath('statuses.approved.count', 1)
            ->assertJsonPath('statuses.rejected.count', 1)
            ->assertJsonPath('last_30_days', 120000)   // la dépense rejetée et celle d'octobre ne comptent pas
            ->assertJsonPath('total_count', 3)
            ->assertJsonPath('linked_percent', 0);
    }

    public function test_le_cout_d_une_piece_administrative_devient_une_demande_de_depense(): void
    {
        $asf = $this->within($this->josa, fn () => AdminPieceType::where('code', 'ASF')->first());

        $piece = $this->actingIn($this->josa, $this->admin)->postJson('/api/company-admin-pieces', [
            'admin_piece_type_id' => $asf->id, 'issued_at' => '2026-11-28', 'cost' => 2000,
        ])->assertCreated()->assertJsonPath('expense.amount', 2000)->assertJsonPath('expense.status', 'pending')->json();

        $expense = $this->within($this->josa, fn () => Expense::firstOrFail());
        $this->assertTrue($expense->is_auto);
        $this->assertSame('pieces', $expense->category->code);
        $this->assertSame('2026-11-28', $expense->spent_on->toDateString());

        // Coût corrigé tant que la demande n'est pas validée.
        $this->putJson("/api/company-admin-pieces/{$piece['id']}", [
            'admin_piece_type_id' => $asf->id, 'issued_at' => '2026-11-28', 'cost' => 2500,
        ])->assertOk()->assertJsonPath('expense.amount', 2500);
        $this->assertSame(1, $this->within($this->josa, fn () => Expense::count()));

        // Une fois approuvée, la dépense ne bouge plus, et reste si la pièce est supprimée.
        $this->postJson("/api/expenses/{$expense->id}/approve")->assertOk();
        $this->putJson("/api/company-admin-pieces/{$piece['id']}", [
            'admin_piece_type_id' => $asf->id, 'issued_at' => '2026-11-28', 'cost' => 9000,
        ])->assertOk()->assertJsonPath('expense.amount', 2500);
        $this->deleteJson("/api/company-admin-pieces/{$piece['id']}")->assertOk();
        $this->assertDatabaseHas('expenses', ['id' => $expense->id, 'source_id' => null, 'amount' => 2500]);
    }

    public function test_supprimer_une_piece_retire_sa_demande_en_attente(): void
    {
        $asf = $this->within($this->josa, fn () => AdminPieceType::where('code', 'ASF')->first());
        $piece = $this->actingIn($this->josa, $this->admin)->postJson('/api/company-admin-pieces', [
            'admin_piece_type_id' => $asf->id, 'issued_at' => '2026-11-28', 'cost' => 2000,
        ])->json();

        $this->deleteJson("/api/company-admin-pieces/{$piece['id']}")->assertOk();
        $this->assertDatabaseCount('expenses', 0);
    }

    public function test_alertes_depenses_a_valider_pour_l_administrateur_seulement(): void
    {
        $this->request();

        $admin = collect($this->actingIn($this->josa, $this->admin)->getJson('/api/alerts')->assertOk()->json('data'));
        $this->assertNotNull($admin->firstWhere('key', 'expenses.pending'));
        $this->assertSame('/depenses/validation', $admin->firstWhere('key', 'expenses.pending')['link']);

        $agent = collect($this->actingIn($this->josa, $this->agent)->getJson('/api/alerts')->json('data'));
        $this->assertNull($agent->firstWhere('key', 'expenses.pending'));
        // Les pièces manquantes sont signalées à tous.
        $this->assertSame('orange', $agent->firstWhere('key', 'pieces.'.$this->within($this->josa,
            fn () => AdminPieceType::where('code', 'CNF')->value('id')))['tone']);
    }

    public function test_une_alerte_desactivee_disparait(): void
    {
        $this->request();
        $this->actingIn($this->josa, $this->admin)->putJson('/api/settings', [
            'alerts' => ['validation_on' => false, 'piece_on' => false],
        ])->assertOk()->assertJsonPath('alerts.validation_on', false);

        $this->getJson('/api/alerts')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_les_pieces_expirees_passent_en_rouge(): void
    {
        $this->within($this->josa, fn () => CompanyAdminPiece::create([
            'admin_piece_type_id' => AdminPieceType::where('code', 'AJE')->value('id'),
            'issued_at' => '2026-08-01', 'expires_at' => '2026-10-30',
        ]));

        $alerts = collect($this->actingIn($this->josa, $this->agent)->getJson('/api/alerts')->json('data'));
        $this->assertSame('red', $alerts->first()['tone']);
        $this->assertSame('AJE expirée', $alerts->first()['title']);
    }
}

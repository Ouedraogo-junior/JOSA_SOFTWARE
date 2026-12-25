<?php

namespace App\Modules\Markets\Tests;

use App\Modules\Catalog\Models\ContractingAuthority;
use App\Modules\Core\Models\Structure;
use App\Modules\Core\Models\User;
use App\Modules\Core\Support\Role;
use App\Modules\Core\Tests\Concerns\ActsInStructure;
use App\Modules\Expenses\Models\Expense;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class AwardTest extends TestCase
{
    use ActsInStructure, RefreshDatabase;

    private Structure $josa;

    private User $admin;

    private User $agent;

    private int $authority;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-03 10:00:00');
        $this->josa = Structure::factory()->create();
        $this->admin = $this->memberOf($this->josa, Role::Admin);
        $this->agent = $this->memberOf($this->josa, Role::Agent);
        $this->authority = $this->within($this->josa, fn () => ContractingAuthority::create(['name' => 'Centre Hospitalier Régional de Dori', 'acronym' => 'CHR-DR', 'city' => 'Dori'])->id);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** Marché soumis (étape 6 en cours), deux lots : 10 625 000 FCFA HTVA au total. */
    private function submitted(string $mode = 'HTVA', int $lots = 2): array
    {
        $m = $this->actingIn($this->josa, $this->agent)->postJson('/api/markets', [
            'title' => 'Acquisition de matériels de bureau', 'contracting_authority_id' => $this->authority,
            'amounts_mode' => $mode, 'lots_count' => $lots, 'execution_days' => 45, 'notice_reference' => 'N°2026-11/MS/SG/CHR-DR',
        ])->assertCreated()->json();
        $this->putJson("/api/markets/{$m['id']}/lots/{$m['lots'][0]['id']}", ['name' => 'Lot 1 : mobilier', 'items' => [
            ['designation' => 'Bureau agent', 'unit' => 'Unité', 'quantity' => 10, 'unit_price' => 300000],
            ['designation' => 'Chaise visiteur', 'unit' => 'Unité', 'quantity' => 60, 'unit_price' => 50000],
        ]])->assertOk();
        if ($lots > 1) {
            $this->putJson("/api/markets/{$m['id']}/lots/{$m['lots'][1]['id']}", ['name' => 'Lot 2 : armoires', 'items' => [
                ['designation' => 'Armoire métallique', 'unit' => 'Unité', 'quantity' => 25, 'unit_price' => 185000],
            ]])->assertOk();
        }
        $this->putJson("/api/markets/{$m['id']}/steps/financiere", ['complete' => true])->assertOk();
        $this->putJson("/api/markets/{$m['id']}/steps/technique", ['technical_pieces' => ['garde'], 'complete' => true])->assertOk();

        return $this->putJson("/api/markets/{$m['id']}/steps/soumission", ['submitted_at' => '2026-12-01 09:00', 'complete' => true])
            ->assertOk()->assertJsonPath('current_step', 'administratif')->assertJsonPath('status', 'resultat_attendu')->json();
    }

    private function step(array $m, string $step, array $data, bool $complete = false)
    {
        return $this->putJson("/api/markets/{$m['id']}/steps/{$step}", $data + ['complete' => $complete]);
    }

    public function test_non_retenu_puis_recours(): void
    {
        $m = $this->submitted();
        [$l1, $l2] = array_column($m['lots'], 'id');

        $this->step($m, 'resultat', ['lots' => [['id' => $l1, 'result' => 'non_retenu']]])->assertOk()
            ->assertJsonPath('status', 'resultat_attendu');                    // un lot encore en attente
        $this->step($m, 'resultat', ['lots' => [['id' => $l2, 'result' => 'non_retenu']], 'result_remarks' => 'Offre jugée plus chère.'])
            ->assertOk()->assertJsonPath('status', 'perdu')->assertJsonPath('status_label', 'Perdu');

        $this->step($m, 'resultat', ['appeal_arguments' => 'Le moins-disant ne remplit pas les conditions de qualification.', 'appeal_date' => '2026-12-03', 'appeal_status' => 'en_cours'])
            ->assertOk()->assertJsonPath('status', 'en_recours')->assertJsonPath('appeal_status', 'en_cours');

        $this->step($m, 'resultat', [], true)->assertUnprocessable()->assertJsonValidationErrors('lots');
        $this->step($m, 'resultat', ['appeal_status' => 'rejete'])->assertOk()->assertJsonPath('status', 'perdu');
    }

    public function test_retenu_ajustements_et_proforma_numerotee(): void
    {
        $m = $this->submitted();
        [$l1, $l2] = array_column($m['lots'], 'id');
        $bureau = $m['lots'][0]['items'][0]['id'];

        $r = $this->step($m, 'resultat', [
            'lots' => [['id' => $l1, 'result' => 'retenu'], ['id' => $l2, 'result' => 'non_retenu']],
            'adjustments' => [['id' => $bureau, 'quantity' => 12, 'unit_price' => 300000]],
        ], true)->assertOk();

        $r->assertJsonPath('current_step', 'contrat')
            ->assertJsonPath('status', 'gagne')
            ->assertJsonPath('proforma_number', 'PF-2026-001')
            ->assertJsonPath('lots.0.items.0.awarded_quantity', 12)
            ->assertJsonPath('lots.0.items.0.awarded_unit_price', null)      // inchangé : pas d'ajustement
            ->assertJsonPath('lots.0.items.0.quantity', 10)                  // l'offre déposée reste intacte
            ->assertJsonPath('awarded_totals.ht', 6600000)                   // 12 × 300 000 + 60 × 50 000
            ->assertJsonPath('totals.ht', 10625000);                     // offre déposée : 6 000 000 + 4 625 000

        $html = $this->getJson("/api/markets/{$m['id']}/documents/proforma")->assertOk()->json('sections.0.html');
        $this->assertStringContainsString('FACTURE PROFORMA', $html);
        $this->assertStringContainsString('N° PF-2026-001', $html);
        $this->assertStringContainsString('Centre Hospitalier Régional de Dori (CHR-DR)', $html);
        $this->assertStringContainsString("3\u{00A0}600\u{00A0}000", $html);
        $this->assertStringNotContainsString('Armoire', $html);              // lot non retenu
        $this->assertStringContainsString('six millions six cent mille', $html);

        // Un second marché prend le numéro suivant ; le numéro ne change plus.
        $other = $this->submitted('HTVA', 1);
        $this->step($other, 'resultat', ['lots' => [['id' => $other['lots'][0]['id'], 'result' => 'retenu']]])->assertOk()->assertJsonPath('proforma_number', null);
        $this->postJson("/api/markets/{$other['id']}/proforma")->assertOk()->assertJsonPath('proforma_number', 'PF-2026-002');
        $this->postJson("/api/markets/{$other['id']}/proforma")->assertOk()->assertJsonPath('proforma_number', 'PF-2026-002');
    }

    public function test_numerotation_continue_et_prefixe(): void
    {
        $this->actingIn($this->josa, $this->admin)->putJson('/api/settings', ['numbering' => ['mode' => 'continuous', 'proforma_prefix' => 'PRO', 'digits' => 4]])->assertOk();
        $m = $this->submitted('HTVA', 1);
        $this->step($m, 'resultat', ['lots' => [['id' => $m['lots'][0]['id'], 'result' => 'retenu']]], true)
            ->assertOk()->assertJsonPath('proforma_number', 'PRO-0001');
    }

    public function test_contrat_ordre_de_service_et_compte_a_rebours(): void
    {
        $m = $this->submitted('HTVA', 1);
        $this->step($m, 'resultat', ['lots' => [['id' => $m['lots'][0]['id'], 'result' => 'retenu']]], true)->assertOk();

        $this->step($m, 'contrat', ['contract_received_on' => '2026-11-10'], true)->assertUnprocessable()->assertJsonValidationErrors('service_order_on');
        $this->step($m, 'contrat', ['contract_received_on' => '2026-11-10', 'contract_sent_on' => '2026-11-05'])->assertUnprocessable()->assertJsonValidationErrors('contract_sent_on');

        $this->step($m, 'contrat', [
            'contract_received_on' => '2026-10-20', 'contract_sent_on' => '2026-10-22', 'contract_returned_on' => '2026-10-28', 'service_order_on' => '2026-10-30',
        ], true)->assertOk()
            ->assertJsonPath('current_step', 'enregistrement')
            ->assertJsonPath('execution_end', '2026-12-14')                // 30/10 + 45 jours
            ->assertJsonPath('execution_days_left', 11);

        $alert = fn () => collect($this->getJson('/api/alerts')->json('data'))->firstWhere('key', "markets.execution.{$m['id']}");
        $this->assertSame("Fin d'exécution dans 11 jour(s) — CHR-DR", $alert()['title']);
        $this->assertSame('amber', $alert()['tone']);
        Carbon::setTestNow('2026-12-10');
        $this->assertSame('orange', $alert()['tone']);
        Carbon::setTestNow('2026-12-16');
        $this->assertSame('Exécution en retard de 2 jour(s) — CHR-DR', $alert()['title']);
    }

    public function test_enregistrement_saisi_par_l_agent_valide_par_l_administrateur(): void
    {
        // Exemple du cahier des charges : 10 625 000 FCFA HTVA → 318 750 FCFA de frais, plus le droit saisi.
        $m = $this->submitted();
        $this->step($m, 'resultat', ['lots' => [['id' => $m['lots'][0]['id'], 'result' => 'retenu'], ['id' => $m['lots'][1]['id'], 'result' => 'retenu']]], true)->assertOk();
        $this->step($m, 'contrat', ['service_order_on' => '2026-11-20'], true)->assertOk();

        $r = $this->step($m, 'enregistrement', ['registration_on' => '2026-12-02', 'registration_duty' => 6000])->assertOk()
            ->assertJsonPath('registration.amount', 10625000)
            ->assertJsonPath('registration.fees', 318750)
            ->assertJsonPath('registration.total', 324750)
            ->assertJsonPath('registration.validated_at', null);

        $this->step($m, 'enregistrement', [], true)->assertUnprocessable()->assertJsonValidationErrors('registration_on');
        $this->postJson("/api/markets/{$m['id']}/registration/validate")->assertForbidden();

        $admin = collect($this->actingIn($this->josa, $this->admin)->getJson('/api/alerts')->json('data'))->firstWhere('key', "markets.registration.{$m['id']}");
        $this->assertSame('Enregistrement à valider — CHR-DR', $admin['title']);
        $this->assertNull(collect($this->actingIn($this->josa, $this->agent)->getJson('/api/alerts')->json('data'))->firstWhere('key', "markets.registration.{$m['id']}"));

        $this->actingIn($this->josa, $this->admin)->postJson("/api/markets/{$m['id']}/registration/validate")->assertOk()
            ->assertJsonPath('registration.rate', 3)
            ->assertJsonPath('registration.validated_by', $this->admin->name);

        $expense = $this->within($this->josa, fn () => Expense::whereHas('category', fn ($q) => $q->where('code', 'enregistrement'))->firstOrFail());
        $this->assertSame(324750, $expense->amount);
        $this->assertSame('approved', $expense->status);
        $this->assertSame($m['id'], $expense->subject_id);

        // Le taux est figé : un changement de paramètre ne modifie pas un enregistrement validé.
        $this->putJson('/api/settings', ['rates' => ['registration' => 5]])->assertOk();
        $this->getJson("/api/markets/{$m['id']}")->assertJsonPath('registration.total', 324750);
        $this->step($m, 'enregistrement', ['registration_duty' => 1])->assertStatus(409);

        // Correction possible : annuler la validation retire la dépense.
        $this->deleteJson("/api/markets/{$m['id']}/registration/validate")->assertOk()->assertJsonPath('registration.validated_at', null);
        $this->assertDatabaseMissing('expenses', ['id' => $expense->id]);
        $this->postJson("/api/markets/{$m['id']}/registration/validate")->assertOk();

        $this->actingIn($this->josa, $this->agent);
        $this->step($m, 'enregistrement', [], true)->assertOk()->assertJsonPath('current_step', 'financement');
    }

    public function test_l_achat_et_l_enregistrement_sont_deux_depenses_distinctes(): void
    {
        $m = $this->submitted('HTVA', 1);
        $this->step($m, 'achat', ['purchased_on' => '2026-11-01', 'purchase_amount' => 20000])->assertOk();
        $this->step($m, 'resultat', ['lots' => [['id' => $m['lots'][0]['id'], 'result' => 'retenu']]], true)->assertOk();
        $this->step($m, 'contrat', ['service_order_on' => '2026-11-20'], true)->assertOk();
        $this->step($m, 'enregistrement', ['registration_on' => '2026-12-02', 'registration_duty' => 6000])->assertOk();
        $this->actingIn($this->josa, $this->admin)->postJson("/api/markets/{$m['id']}/registration/validate")->assertOk();

        $this->assertSame(2, $this->within($this->josa, fn () => Expense::where('subject_id', $m['id'])->count()));
    }
}

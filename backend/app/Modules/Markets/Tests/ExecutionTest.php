<?php

namespace App\Modules\Markets\Tests;

use App\Modules\Catalog\Models\ContractingAuthority;
use App\Modules\Core\Models\Structure;
use App\Modules\Core\Models\User;
use App\Modules\Core\Support\Role;
use App\Modules\Core\Tests\Concerns\ActsInStructure;
use App\Modules\Expenses\Models\Expense;
use App\Modules\Markets\Models\Market;
use App\Modules\Settings\Models\Bank;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Étapes 10 à 12 : financement, exécution (livraisons, PV, facture), paiement et clôture. */
class ExecutionTest extends TestCase
{
    use ActsInStructure, RefreshDatabase;

    private Structure $josa;

    private User $admin;

    private User $agent;

    private int $authority;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-08 10:00:00');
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

    /** Marché gagné, enregistré : étape 9 en cours. 6 000 000 FCFA HTVA ; OS le 01/11, 30 jours : fin le 01/12. */
    private function registered(): array
    {
        $m = $this->actingIn($this->josa, $this->agent)->postJson('/api/markets', [
            'title' => 'Acquisition de matériels de bureau', 'contracting_authority_id' => $this->authority,
            'amounts_mode' => 'HTVA', 'lots_count' => 1, 'execution_days' => 30,
        ])->assertCreated()->json();
        $this->putJson("/api/markets/{$m['id']}/lots/{$m['lots'][0]['id']}", ['name' => 'Lot unique', 'items' => [
            ['designation' => 'Bureau agent', 'unit' => 'Unité', 'quantity' => 10, 'unit_price' => 300000],
            ['designation' => 'Chaise visiteur', 'unit' => 'Unité', 'quantity' => 60, 'unit_price' => 50000],
        ]])->assertOk();
        foreach ([['financiere', []], ['technique', ['technical_pieces' => ['garde']]], ['soumission', ['submitted_at' => '2026-10-01 09:00']],
            ['resultat', ['lots' => [['id' => $m['lots'][0]['id'], 'result' => 'retenu']]]], ['contrat', ['service_order_on' => '2026-11-01']]] as [$step, $data]) {
            $this->putJson("/api/markets/{$m['id']}/steps/{$step}", $data + ['complete' => true])->assertOk();
        }
        $this->putJson("/api/markets/{$m['id']}/steps/enregistrement", ['registration_on' => '2026-11-03', 'registration_duty' => 6000])->assertOk();
        $this->actingIn($this->josa, $this->admin)->postJson("/api/markets/{$m['id']}/registration/validate")->assertOk();

        return $this->putJson("/api/markets/{$m['id']}/steps/enregistrement", ['complete' => true])
            ->assertOk()->assertJsonPath('current_step', 'financement')->json();
    }

    private function step(array $m, string $step, array $data, bool $complete = false)
    {
        return $this->putJson("/api/markets/{$m['id']}/steps/{$step}", $data + ['complete' => $complete]);
    }

    private function expense(array $m, string $code): ?Expense
    {
        return $this->within($this->josa, fn () => Expense::whereHas('category', fn ($q) => $q->where('code', $code))
            ->where('subject_id', $m['id'])->where('is_auto', true)->first());
    }

    public function test_les_etapes_10_a_12_sont_reservees_a_l_administrateur(): void
    {
        $m = $this->registered();
        $this->actingIn($this->josa, $this->agent);
        $this->step($m, 'financement', ['funding_origin' => 'fonds_propres'])->assertForbidden();
        $this->postJson("/api/markets/{$m['id']}/deliveries", [])->assertForbidden();
        $this->getJson("/api/markets/{$m['id']}")->assertOk()->assertJsonPath('margin', null)
            ->assertJsonPath('steps.9.locked_for_me', true)->assertJsonPath('steps.9.available', true);
    }

    public function test_pret_bancaire_les_interets_deviennent_une_depense(): void
    {
        $m = $this->registered();
        $bank = $this->within($this->josa, fn () => Bank::where('name', 'Coris Bank International')->value('id'));

        $this->step($m, 'financement', ['funding_origin' => 'pret', 'funding_amount' => 4000000, 'funding_on' => '2026-11-05'], true)
            ->assertUnprocessable()->assertJsonValidationErrors(['funding_bank_id']);

        // 4 000 000 × 9 % × 6 / 12 = 180 000 ; + 25 000 de frais.
        $this->step($m, 'financement', [
            'funding_origin' => 'pret', 'funding_bank_id' => $bank, 'funding_amount' => 4000000, 'funding_on' => '2026-11-05',
            'funding_rate' => 9, 'funding_months' => 6, 'funding_fees' => 25000, 'funding_repayment_on' => '2027-05-05',
        ])->assertOk()->assertJsonPath('funding_interest', 180000)->assertJsonPath('auto_expenses.interets.amount', 205000)
            ->assertJsonPath('auto_expenses.interets.status', Expense::PENDING);
        $this->assertSame('Coris Bank International', $this->expense($m, 'interets')->beneficiary);

        // Fonds propres : plus d'intérêts, la demande en attente est retirée.
        $this->step($m, 'financement', ['funding_origin' => 'fonds_propres', 'funding_amount' => 4000000, 'funding_on' => '2026-11-05'], true)
            ->assertOk()->assertJsonPath('funding_interest', 0)->assertJsonPath('funding_bank_id', null)
            ->assertJsonPath('current_step', 'execution')->assertJsonPath('status', 'en_execution');
        $this->assertNull($this->expense($m, 'interets'));
    }

    public function test_execution_exterieure_livraisons_partielles_pv_et_facture(): void
    {
        $m = $this->registered();
        $this->step($m, 'financement', ['funding_origin' => 'fonds_propres', 'funding_amount' => 6000000, 'funding_on' => '2026-11-02'], true)->assertOk();

        // Coûts de l'exécution extérieure : une dépense à valider par rubrique.
        $this->step($m, 'execution', ['execution_type' => 'exterieure', 'execution_external' => [
            'supplier' => ['name' => 'Supermax Healthcare', 'country' => 'Malaisie', 'amount' => 2450000, 'unknown' => 'x'],
            'transport' => ['mode' => 'Bateau', 'forwarder' => 'SDV Burkina', 'amount' => 620000],
            'customs' => ['amount' => 380000],
        ]])->assertOk()->assertJsonPath('execution_external.supplier.country', 'Malaisie')
            ->assertJsonMissingPath('execution_external.supplier.unknown')
            ->assertJsonPath('auto_expenses.marchandises.amount', 2450000)->assertJsonPath('auto_expenses.douane.amount', 380000);
        $this->assertSame('Direction Générale des Douanes', $this->expense($m, 'douane')->beneficiary);

        $items = array_column($m['lots'][0]['items'], 'id');
        // Plus que le reste à livrer : refusé.
        $this->postJson("/api/markets/{$m['id']}/deliveries", ['delivered_on' => '2026-11-20', 'lines' => [['item_id' => $items[0], 'quantity' => 11]]])
            ->assertUnprocessable()->assertJsonValidationErrors(['lines.0.quantity']);
        $this->postJson("/api/markets/{$m['id']}/deliveries", ['delivered_on' => '2026-11-20', 'lines' => [['item_id' => $items[0], 'quantity' => 0]]])
            ->assertUnprocessable()->assertJsonValidationErrors(['lines']);

        $first = $this->postJson("/api/markets/{$m['id']}/deliveries", ['delivered_on' => '2026-11-20', 'receiver' => 'M. Diallo',
            'lines' => [['item_id' => $items[0], 'quantity' => 10], ['item_id' => $items[1], 'quantity' => 40]]])
            ->assertOk()->assertJsonPath('deliveries.0.number', 'BL-2026-001')
            ->assertJsonPath('lots.0.items.1.delivered_quantity', 40)->json();
        $this->postJson("/api/markets/{$m['id']}/deliveries", ['delivered_on' => '2026-12-04', 'lines' => [['item_id' => $items[1], 'quantity' => 20]]])
            ->assertOk()->assertJsonPath('deliveries.1.number', 'BL-2026-002');

        // Bordereau : commandé, livré, reste.
        $html = $this->getJson("/api/markets/{$m['id']}/documents/livraison?delivery={$first['delivery_id']}")->assertOk()->json('sections.0.html');
        $this->assertStringContainsString('BL-2026-001', $html);
        $this->assertStringContainsString('M. Diallo', $html);

        // Terminer sans PV : refusé ; avec PV le 04/12 (3 jours après la fin prévue) : facture numérotée, étape paiement.
        $this->step($m, 'execution', [], true)->assertUnprocessable()->assertJsonValidationErrors(['reception_pv_on']);
        $done = $this->step($m, 'execution', ['reception_pv_on' => '2026-12-04'], true)->assertOk()
            ->assertJsonPath('invoice_number', 'FAC-2026-001')->assertJsonPath('current_step', 'paiement')->assertJsonPath('status', 'paiement')
            ->assertJsonPath('delay_days', 3)->json();
        // 6 000 000 × 0,1 % × 3 jours = 18 000.
        $this->assertSame(18000, $done['settlement']['penalty_proposed']);
        $this->postJson("/api/markets/{$m['id']}/deliveries", ['delivered_on' => '2026-12-05', 'lines' => [['item_id' => $items[1], 'quantity' => 0]]])
            ->assertStatus(409);

        $invoice = $this->getJson("/api/markets/{$m['id']}/documents/facture")->assertOk()->json('sections.0.html');
        $this->assertStringContainsString('FAC-2026-001', $invoice);
        $this->assertStringContainsString('Arrêtée la présente facture', $invoice);
        $this->assertStringContainsString('Délai de livraison', $invoice);
        // Dossier de paiement : 5 pièces, rien encore ; une alerte le rappelle.
        $dossier = collect($done['payment_dossier']);
        $this->assertSame(['aje', 'pv', 'livraison', 'contrat', 'facture'], $dossier->pluck('key')->all());
        $this->assertSame(0, $dossier->whereNotNull('file')->count());
        $this->actingIn($this->josa, $this->admin);
        $alert = collect($this->getJson('/api/alerts')->json('data'))->firstWhere('key', "markets.payment_dossier.{$m['id']}");
        $this->assertStringStartsWith('Dossier de paiement incomplet (0/5)', $alert['title']);

        // Facture timbrée jointe ; une seconde remplace la première.
        $scan = fn () => $this->postJson('/api/files', ['file' => UploadedFile::fake()->create('facture.pdf', 20, 'application/pdf')])->json('id');
        $this->postJson("/api/markets/{$m['id']}/files", ['file_id' => $scan(), 'step' => 'paiement', 'label' => 'inconnue'])->assertUnprocessable();
        $this->postJson("/api/markets/{$m['id']}/files", ['file_id' => $scan(), 'step' => 'paiement', 'label' => 'facture'])->assertCreated();
        $r = $this->postJson("/api/markets/{$m['id']}/files", ['file_id' => $scan(), 'step' => 'paiement', 'label' => 'facture'])->assertCreated();
        $this->assertCount(1, collect($r->json('files'))->where('step', 'paiement'));
        $this->assertSame('joint', collect($r->json('payment_dossier'))->firstWhere('key', 'facture')['source']);
        $alert = collect($this->getJson('/api/alerts')->json('data'))->firstWhere('key', "markets.payment_dossier.{$m['id']}");
        $this->assertStringStartsWith('Dossier de paiement incomplet (1/5)', $alert['title']);
    }

    public function test_decompte_encaissements_validation_et_cloture(): void
    {
        $m = $this->registered();
        $this->step($m, 'financement', ['funding_origin' => 'fonds_propres', 'funding_amount' => 6000000, 'funding_on' => '2026-11-02'], true)->assertOk();
        $this->step($m, 'execution', ['reception_pv_on' => '2026-11-28'], true)->assertOk()->assertJsonPath('delay_days', 0);

        // Décompte : 6 000 000 − 5 % de retenue (300 000) − 100 000 d'impôts retenus = 5 600 000.
        $s = $this->step($m, 'paiement', ['withheld_taxes' => 100000, 'penalty_amount' => 0])->assertOk()->json('settlement');
        $this->assertSame([6000000, 300000, 0, 5600000, '2027-11-28'], [$s['base'], $s['retention'], $s['penalty'], $s['net'], $s['retention_due_on']]);

        $receipt = $this->postJson("/api/markets/{$m['id']}/receipts", ['received_on' => '2026-12-06', 'amount' => 5600000, 'mode' => 'Virement', 'reference' => 'Trésor OP 2026/1200'])
            ->assertOk()->assertJsonPath('settlement.received', 0)->assertJsonPath('settlement.pending', 5600000)->json('receipts.0.id');

        $this->step($m, 'paiement', [], true)->assertUnprocessable()->assertJsonValidationErrors(['receipts']);
        $this->postJson("/api/markets/{$m['id']}/receipts/{$receipt}/validate")->assertOk()
            ->assertJsonPath('settlement.received', 5600000)->assertJsonPath('settlement.remaining', 0)
            ->assertJsonPath('margin.receipts', 5600000);

        $this->step($m, 'paiement', [], true)->assertOk()->assertJsonPath('status', 'cloture')->assertJsonPath('status_label', 'Clôturé')
            ->assertJsonPath('steps.10.state', 'done');
        $this->postJson("/api/markets/{$m['id']}/receipts", ['received_on' => '2026-12-07', 'amount' => 1, 'mode' => 'Virement'])->assertStatus(409);

        // Réouverture pour la restitution de la retenue.
        $this->deleteJson("/api/markets/{$m['id']}/close")->assertOk()->assertJsonPath('status', 'paiement')->assertJsonPath('closed_at', null);
        $this->postJson("/api/markets/{$m['id']}/receipts", ['kind' => 'retenue', 'received_on' => '2026-12-08', 'amount' => 300000, 'mode' => 'Virement'])
            ->assertOk()->assertJsonPath('settlement.retention_received', 0);
    }

    public function test_cloture_avec_reste_a_percevoir_a_confirmer(): void
    {
        $m = $this->registered();
        $this->step($m, 'financement', ['funding_origin' => 'fonds_propres', 'funding_amount' => 6000000, 'funding_on' => '2026-11-02'], true)->assertOk();
        $this->step($m, 'execution', ['reception_pv_on' => '2026-12-06'], true)->assertOk();

        // 5 jours de retard : 30 000 proposés ; une valeur saisie remplace le calcul.
        $this->step($m, 'paiement', ['penalty_amount' => 30000])->assertOk()->assertJsonPath('settlement.penalty_overridden', false);
        $this->step($m, 'paiement', ['penalty_amount' => 12000])->assertOk()->assertJsonPath('settlement.penalty', 12000)
            ->assertJsonPath('settlement.penalty_overridden', true);

        $this->step($m, 'paiement', [], true)->assertUnprocessable()->assertJsonValidationErrors(['remaining']);
        $this->step($m, 'paiement', ['force' => true], true)->assertOk()->assertJsonPath('status', 'cloture');
    }

    public function test_alertes_paiement_retenue_et_remboursement(): void
    {
        $m = $this->registered();
        $bank = $this->within($this->josa, fn () => Bank::where('name', 'Coris Bank International')->value('id'));
        $this->step($m, 'financement', ['funding_origin' => 'prefinancement', 'funding_bank_id' => $bank, 'funding_amount' => 3000000,
            'funding_on' => '2026-11-02', 'funding_repayment_on' => '2026-12-15'], true)->assertOk();
        $this->step($m, 'execution', ['reception_pv_on' => '2025-12-20'], true)->assertUnprocessable()->assertJsonValidationErrors(['reception_pv_on']);
        $this->step($m, 'execution', ['reception_pv_on' => '2026-11-25'], true)->assertOk();
        $this->postJson("/api/markets/{$m['id']}/receipts", ['received_on' => '2026-12-06', 'amount' => 1000000, 'mode' => 'Chèque'])->assertOk();
        $this->within($this->josa, fn () => Market::whereKey($m['id'])->update(['invoice_date' => '2026-09-01', 'reception_pv_on' => '2025-12-20']));

        $titles = collect($this->getJson('/api/alerts')->assertOk()->json('data'))->pluck('title')->implode(' | ');
        $this->assertStringContainsString('Encaissement à valider — CHR-DR', $titles);
        $this->assertStringContainsString('Paiement attendu depuis 98 jours — CHR-DR', $titles);
        $this->assertStringContainsString('Retenue de garantie à réclamer — CHR-DR', $titles);
        $this->assertStringContainsString('Remboursement dans 7 jour(s) — CHR-DR', $titles);
    }
}

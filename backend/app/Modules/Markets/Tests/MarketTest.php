<?php

namespace App\Modules\Markets\Tests;

use App\Modules\Catalog\Models\ContractingAuthority;
use App\Modules\Catalog\Models\Product;
use App\Modules\Core\Models\Structure;
use App\Modules\Core\Models\User;
use App\Modules\Core\Support\Role;
use App\Modules\Core\Tests\Concerns\ActsInStructure;
use App\Modules\Expenses\Models\Expense;
use App\Modules\Settings\Models\Bank;
use App\Modules\Settings\Models\ExpenseCategory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MarketTest extends TestCase
{
    use ActsInStructure, RefreshDatabase;

    private Structure $josa;

    private User $admin;

    private User $agent;

    private int $authority;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Carbon::setTestNow('2026-12-02 10:00:00');
        $this->josa = Structure::factory()->create();
        $this->admin = $this->memberOf($this->josa, Role::Admin);
        $this->agent = $this->memberOf($this->josa, Role::Agent);
        $this->authority = $this->within($this->josa, fn () => ContractingAuthority::create([
            'name' => 'Centre Hospitalier Universitaire Yalgado Ouédraogo', 'acronym' => 'CHU-YO', 'city' => 'Ouagadougou',
        ])->id);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function create(array $override = [], ?User $as = null): array
    {
        return $this->actingIn($this->josa, $as ?? $this->agent)->postJson('/api/markets', $override + [
            'title' => 'Acquisition de consommables médico-chirurgicaux au profit du CHU Yalgado Ouédraogo',
            'contracting_authority_id' => $this->authority,
            'notice_reference' => 'N°2026-034/MS/SG/CHU-YO/DG/PRM',
            'notice_date' => '2026-11-20',
            'file_price' => 50000,
            'budget' => 28000000,
            'bond_amount' => 600000,
            'execution_days' => 60,
            'deposit_deadline' => '2026-12-07 09:00',
            'amounts_mode' => 'TTC',
            'lots_count' => 2,
        ])->assertCreated()->json();
    }

    private function upload(): int
    {
        return $this->postJson('/api/files', ['file' => UploadedFile::fake()->create('recu.pdf', 30, 'application/pdf')])
            ->assertCreated()->json('id');
    }

    private function step(array $m, string $step, array $data, bool $complete = false)
    {
        return $this->putJson("/api/markets/{$m['id']}/steps/{$step}", $data + ['complete' => $complete]);
    }

    private function items(): array
    {
        return [
            ['designation' => 'Seringue 5 ml', 'origin' => 'Chine', 'unit' => 'Boîte de 100', 'quantity' => 1200, 'unit_price' => 4500, 'delivery_time' => '30 jours'],
            ['designation' => 'Compresse stérile', 'quantity' => 400, 'unit_price' => 2750],
        ];
    }

    public function test_creation_d_un_marche_avec_ses_lots(): void
    {
        $m = $this->create();

        $this->assertSame('preparation', $m['status']);
        $this->assertSame('En préparation', $m['status_label']);
        $this->assertSame('achat', $m['current_step']);
        $this->assertSame(['Lot 1', 'Lot 2'], array_column($m['lots'], 'name'));
        $this->assertSame(5, $m['deposit_days_left']);
        $this->assertCount(11, $m['steps']);
        $this->assertCount(12, $m['technical_pieces']);
        $this->assertSame('current', $m['steps'][0]['state']);
        $this->assertTrue($m['steps'][2]['open'], 'Étapes 1 et 2 non bloquantes : l’offre financière est ouverte.');
        $this->assertFalse($m['steps'][3]['open']);
        $this->assertTrue($m['steps'][8]['locked_for_me']);
        $this->assertFalse($m['can_delete']);

        $single = $this->create(['lots_count' => 1, 'amounts_mode' => 'HTVA']);
        $this->assertSame(['Lot unique'], array_column($single['lots'], 'name'));
    }

    public function test_validation_de_la_fiche(): void
    {
        $this->actingIn($this->josa, $this->agent)->postJson('/api/markets', ['amounts_mode' => 'EUR'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['title', 'contracting_authority_id', 'amounts_mode']);

        $other = Structure::factory()->create();
        $foreign = $this->within($other, fn () => ContractingAuthority::create(['name' => 'Autre'])->id);
        $this->postJson('/api/markets', ['title' => 'x', 'contracting_authority_id' => $foreign, 'amounts_mode' => 'HTVA'])
            ->assertUnprocessable()->assertJsonValidationErrors('contracting_authority_id');
    }

    public function test_liste_recherche_statuts_et_isolation(): void
    {
        $this->create();
        $this->create(['title' => 'Fourniture de lits', 'notice_reference' => 'N°2026-99/CHR-K']);

        $this->getJson('/api/markets')->assertOk()->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.title', 'Fourniture de lits')
            ->assertJsonPath('data.0.authority.acronym', 'CHU-YO');
        $this->getJson('/api/markets?q=CHR-K')->assertJsonPath('meta.total', 1);
        $this->getJson('/api/markets?q=yalgado')->assertJsonPath('meta.total', 2);
        $this->getJson('/api/markets?status=soumis')->assertJsonPath('meta.total', 0);
        $this->getJson('/api/markets/statuses')->assertOk()->assertJsonPath('0.key', 'preparation')->assertJsonPath('0.count', 2);

        $this->actingIn(Structure::factory()->create())->getJson('/api/markets')->assertJsonPath('meta.total', 0);
    }

    public function test_etape_1_achat_du_dossier_cree_la_depense_du_marche(): void
    {
        $m = $this->create();

        $this->step($m, 'achat', ['purchased_on' => '2026-11-22', 'purchase_amount' => 50000], true)
            ->assertUnprocessable()->assertJsonValidationErrors('purchase_file_id');

        $file = $this->upload();
        $r = $this->step($m, 'achat', ['purchased_on' => '2026-11-22', 'purchase_amount' => 50000, 'purchase_file_id' => $file], true)
            ->assertOk()
            ->assertJsonPath('current_step', 'caution')
            ->assertJsonPath('steps.0.state', 'done')
            ->assertJsonPath('purchase_file.id', $file);

        $expense = $this->within($this->josa, fn () => Expense::firstOrFail());
        $this->assertSame('pending', $expense->status);
        $this->assertSame('dossier', $expense->category->code);
        $this->assertSame(50000, $expense->amount);
        $this->assertSame('market', $expense->subject_type);
        $this->assertSame($m['id'], $expense->subject_id);
        $this->assertSame($file, $expense->file_id);
        $this->assertTrue($expense->is_auto);

        // Correction du montant tant que la dépense n'est pas validée : la même dépense est mise à jour.
        $this->step($m, 'achat', ['purchased_on' => '2026-11-22', 'purchase_amount' => 45000, 'purchase_file_id' => $file])->assertOk()
            ->assertJsonPath('current_step', 'caution');
        $this->assertSame(1, $this->within($this->josa, fn () => Expense::count()));
        $this->assertSame(45000, $expense->fresh()->amount);

        // Le marché est proposé dans « Marché concerné » et filtre les dépenses.
        $this->getJson('/api/expenses/subjects')->assertJsonPath('data.0.type', 'market')
            ->assertJsonPath('data.0.label', fn ($l) => str_starts_with($l, 'CHU-YO — Acquisition'));
        $this->getJson("/api/expenses?subject=market:{$m['id']}")->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.subject_label', fn ($l) => str_starts_with($l, 'CHU-YO'));
        $this->getJson('/api/expenses/summary')->assertJsonPath('linked_percent', 100);
    }

    public function test_une_depense_manuelle_peut_etre_rattachee_au_marche(): void
    {
        $m = $this->create();
        $transport = $this->within($this->josa, fn () => ExpenseCategory::where('code', 'transport')->value('id'));

        $this->postJson('/api/expenses', [
            'expense_category_id' => $transport, 'label' => 'Transport', 'amount' => 25000, 'spent_on' => '2026-12-01',
            'subject_type' => 'market', 'subject_id' => $m['id'],
        ])->assertCreated()->assertJsonPath('subject_id', $m['id']);

        $this->postJson('/api/expenses', [
            'expense_category_id' => $transport, 'label' => 'Transport', 'amount' => 25000, 'spent_on' => '2026-12-01',
            'subject_type' => 'market', 'subject_id' => 999999,
        ])->assertUnprocessable()->assertJsonValidationErrors('subject_id');
    }

    public function test_etape_2_caution_frais_en_depense_et_banque_ajoutee_sur_place(): void
    {
        $m = $this->create();

        // Un agent ajoute une banque absente de la liste ; le même nom est réutilisé.
        $bank = $this->postJson('/api/banks/quick', ['name' => 'Banque  Commerciale du Burkina'])->assertCreated()->json('id');
        $this->postJson('/api/banks/quick', ['name' => 'banque commerciale du burkina'])->assertOk()->assertJsonPath('id', $bank);

        $this->step($m, 'caution', ['amount' => 600000], true)->assertUnprocessable()->assertJsonValidationErrors('bank_id');

        $this->step($m, 'caution', ['bank_id' => $bank, 'amount' => 650000, 'validity' => '120 jours', 'fees' => 15000], true)
            ->assertOk()
            ->assertJsonPath('bond.status', 'pending')
            ->assertJsonPath('bond.bank.id', $bank)
            ->assertJsonPath('bond_amount', 650000)
            ->assertJsonPath('steps.1.state', 'done')
            ->assertJsonPath('steps.0.state', 'todo')       // achat passé sans être terminé
            ->assertJsonPath('current_step', 'financiere');

        $fees = $this->within($this->josa, fn () => Expense::firstOrFail());
        $this->assertSame('caution', $fees->category->code);
        $this->assertSame(15000, $fees->amount);
        $this->assertSame('Banque Commerciale du Burkina', $fees->beneficiary);
        $this->assertSame($m['id'], $fees->subject_id);

        // La caution obtenue est jointe : accordée.
        $file = $this->upload();
        $this->step($m, 'caution', ['bank_id' => $bank, 'amount' => 650000, 'status' => 'pending', 'file_id' => $file, 'expires_on' => '2027-04-01'])
            ->assertOk()->assertJsonPath('bond.status', 'granted')->assertJsonPath('bond.file.id', $file);
    }

    public function test_les_etapes_1_et_2_ne_bloquent_pas_l_offre_financiere(): void
    {
        $m = $this->create();
        $lot = $m['lots'][0]['id'];

        // L'offre technique reste fermée tant que l'offre financière n'est pas terminée.
        $this->step($m, 'technique', ['technical_pieces' => ['garde']], true)->assertStatus(409);

        $this->putJson("/api/markets/{$m['id']}/lots/{$lot}", ['name' => 'Lot 1 : consommables de soins', 'items' => $this->items()])->assertOk();
        $r = $this->step($m, 'financiere', ['additives' => 'Additif n°1 du 25/11/2026'], true)->assertOk();

        $r->assertJsonPath('current_step', 'technique')
            ->assertJsonPath('steps.0.state', 'todo')
            ->assertJsonPath('steps.1.state', 'todo')
            ->assertJsonPath('steps.2.state', 'done')
            ->assertJsonPath('steps.3.state', 'current')
            ->assertJsonPath('steps.3.open', true)
            ->assertJsonPath('additives', 'Additif n°1 du 25/11/2026');

        // L'achat reste possible ensuite et ne change pas l'étape en cours.
        $this->step($m, 'achat', ['purchased_on' => '2026-11-22', 'purchase_amount' => 50000, 'purchase_file_id' => $this->upload()], true)
            ->assertOk()->assertJsonPath('current_step', 'technique')->assertJsonPath('steps.0.state', 'done');

        $this->step($m, 'technique', ['technical_pieces' => []], true)->assertUnprocessable()->assertJsonValidationErrors('technical_pieces');
        $this->step($m, 'technique', ['technical_pieces' => ['cv', 'garde', 'inconnue']])->assertUnprocessable();
        $this->step($m, 'technique', ['technical_pieces' => ['cv', 'garde']], true)->assertOk()
            ->assertJsonPath('technical_pieces', ['garde', 'cv'])
            ->assertJsonPath('current_step', 'soumission')
            ->assertJsonPath('status', 'soumis');

        // La soumission arrive dans une partie suivante.
        $this->step($m, 'soumission', [], true)->assertStatus(409);
    }

    public function test_offre_financiere_lots_articles_et_montants(): void
    {
        $m = $this->create();
        [$lot1, $lot2] = array_column($m['lots'], 'id');
        $product = $this->within($this->josa, fn () => Product::create(['designation' => 'Gants d’examen', 'reference_price' => 3500])->id);

        $this->step($m, 'financiere', [], true)->assertUnprocessable()->assertJsonValidationErrors('items');

        $r = $this->putJson("/api/markets/{$m['id']}/lots/{$lot1}", ['name' => 'Lot 1 : consommables', 'items' => $this->items()])->assertOk();
        // 1200 × 4500 + 400 × 2750 = 6 500 000 HTVA ; TVA 18 % = 1 170 000 ; TTC 7 670 000.
        $r->assertJsonPath('lots.0.totals.ht', 6500000)
            ->assertJsonPath('lots.0.totals.vat', 1170000)
            ->assertJsonPath('lots.0.totals.offer', 7670000)
            ->assertJsonPath('lots.0.items.0.total_ht', 5400000)
            ->assertJsonPath('lots.0.items.1.position', 2);

        // Modification d'une ligne, suppression d'une autre, ajout depuis le catalogue.
        $first = $r->json('lots.0.items.0.id');
        $this->putJson("/api/markets/{$m['id']}/lots/{$lot1}", ['name' => 'Lot 1 : consommables', 'items' => [
            ['id' => $first, 'designation' => 'Seringue 5 ml', 'quantity' => 1000, 'unit_price' => 4500],
            ['product_id' => $product, 'designation' => 'Gants d’examen', 'quantity' => 0, 'unit_price' => 3500],
        ]])->assertOk()
            ->assertJsonPath('lots.0.items.0.id', $first)
            ->assertJsonCount(2, 'lots.0.items');

        $this->step($m, 'financiere', [], true)->assertUnprocessable()
            ->assertJsonPath('errors.items.0', "Un article n'a pas de quantité ou de prix unitaire.");

        // Une ligne d'un autre lot ne peut pas être modifiée par ce lot.
        $this->putJson("/api/markets/{$m['id']}/lots/{$lot2}", ['name' => 'Lot 2', 'items' => [
            ['id' => $first, 'designation' => 'x', 'quantity' => 1, 'unit_price' => 1],
        ]])->assertUnprocessable();

        // Lots : ajout, suppression, jamais moins d'un.
        $r = $this->postJson("/api/markets/{$m['id']}/lots", [])->assertOk()->assertJsonCount(3, 'lots')->assertJsonPath('lots.2.name', 'Lot 3');
        $this->deleteJson("/api/markets/{$m['id']}/lots/{$r->json('lots.2.id')}")->assertOk()->assertJsonCount(2, 'lots');
        $this->deleteJson("/api/markets/{$m['id']}/lots/{$lot2}")->assertOk();
        $this->deleteJson("/api/markets/{$m['id']}/lots/{$lot1}")->assertStatus(409);
    }

    public function test_lot_unique_renomme_quand_on_ajoute_un_lot(): void
    {
        $m = $this->create(['lots_count' => 1]);
        $this->postJson("/api/markets/{$m['id']}/lots", ['name' => 'Lot 2 : protection'])->assertOk()
            ->assertJsonPath('lots.0.name', 'Lot 1')
            ->assertJsonPath('lots.1.name', 'Lot 2 : protection');
    }

    public function test_pieces_scannees_de_l_offre_technique(): void
    {
        $m = $this->create();
        $file = $this->upload();

        $r = $this->postJson("/api/markets/{$m['id']}/files", ['file_id' => $file, 'step' => 'technique', 'label' => 'RCCM'])
            ->assertCreated()->assertJsonPath('files.0.label', 'RCCM')->assertJsonPath('files.0.file.id', $file);
        $this->deleteJson("/api/markets/{$m['id']}/files/{$r->json('files.0.id')}")->assertOk()->assertJsonCount(0, 'files');
        $this->assertDatabaseMissing('files', ['id' => $file]);
    }

    public function test_alertes_depot_proche_et_caution_bientot_expiree(): void
    {
        $m = $this->create();                                                   // dépôt dans 5 jours
        $this->create(['title' => 'Lointain', 'deposit_deadline' => '2027-02-01 09:00']);

        $bank = $this->within($this->josa, fn () => Bank::first()->id);
        $this->step($m, 'caution', ['bank_id' => $bank, 'amount' => 600000, 'status' => 'granted', 'expires_on' => '2026-12-08'])->assertOk();

        $alerts = collect($this->getJson('/api/alerts')->json('data'));
        $deposit = $alerts->firstWhere('key', "markets.deposit.{$m['id']}");
        $this->assertSame('Dépôt dans 5 jour(s) — CHU-YO', $deposit['title']);
        $this->assertSame("/marches/public/{$m['id']}", $deposit['link']);
        $this->assertCount(1, $alerts->filter(fn ($a) => str_starts_with($a['key'], 'markets.deposit.')));
        $this->assertSame('Caution expire dans 6 jour(s) — CHU-YO', $alerts->first(fn ($a) => str_starts_with($a['key'], 'markets.bond.'))['title']);

        Carbon::setTestNow('2026-12-09 10:00:00');
        $alerts = collect($this->getJson('/api/alerts')->json('data'));
        $this->assertSame('red', $alerts->firstWhere('key', "markets.deposit.{$m['id']}")['tone']);
        $this->assertSame('Date de dépôt dépassée — CHU-YO', $alerts->firstWhere('key', "markets.deposit.{$m['id']}")['title']);
    }

    public function test_suppression_par_l_administrateur_seulement(): void
    {
        $m = $this->create();
        $file = $this->upload();
        $this->step($m, 'achat', ['purchased_on' => '2026-11-22', 'purchase_amount' => 50000, 'purchase_file_id' => $file])->assertOk();

        $this->deleteJson("/api/markets/{$m['id']}")->assertForbidden();

        $this->actingIn($this->josa, $this->admin)->deleteJson("/api/markets/{$m['id']}")->assertOk();
        $this->assertDatabaseCount('markets', 0);
        $this->assertDatabaseCount('expenses', 0);      // la dépense automatique en attente part avec le marché
        $this->assertDatabaseMissing('files', ['id' => $file]);
    }

    public function test_un_marche_avec_une_depense_validee_ne_se_supprime_pas(): void
    {
        $m = $this->create([], $this->admin);
        $this->step($m, 'achat', ['purchased_on' => '2026-11-22', 'purchase_amount' => 50000])->assertOk();
        $expense = $this->within($this->josa, fn () => Expense::firstOrFail());
        $this->postJson("/api/expenses/{$expense->id}/approve")->assertOk();

        $this->deleteJson("/api/markets/{$m['id']}")->assertStatus(409);
    }
}

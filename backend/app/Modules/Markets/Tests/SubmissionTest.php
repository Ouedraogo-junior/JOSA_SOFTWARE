<?php

namespace App\Modules\Markets\Tests;

use App\Modules\Catalog\Models\Competitor;
use App\Modules\Catalog\Models\ContractingAuthority;
use App\Modules\Core\Models\Structure;
use App\Modules\Core\Models\User;
use App\Modules\Core\Support\Role;
use App\Modules\Core\Tests\Concerns\ActsInStructure;
use App\Modules\Settings\Models\AdminPieceType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SubmissionTest extends TestCase
{
    use ActsInStructure, RefreshDatabase;

    private Structure $josa;

    private User $agent;

    private int $authority;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Carbon::setTestNow('2026-12-02 10:00:00');
        $this->josa = Structure::factory()->create();
        $this->agent = $this->memberOf($this->josa, Role::Agent);
        $this->authority = $this->within($this->josa, fn () => ContractingAuthority::create(['name' => 'CHU Yalgado Ouédraogo', 'acronym' => 'CHU-YO'])->id);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** Marché prêt à être soumis (offres financière et technique terminées). */
    private function ready(string $title = 'Consommables'): array
    {
        $m = $this->actingIn($this->josa, $this->agent)->postJson('/api/markets', [
            'title' => $title, 'contracting_authority_id' => $this->authority, 'amounts_mode' => 'HTVA', 'deposit_deadline' => '2026-12-05 09:00',
        ])->assertCreated()->json();
        $this->putJson("/api/markets/{$m['id']}/lots/{$m['lots'][0]['id']}", ['name' => 'Lot unique', 'items' => [
            ['designation' => 'Seringue', 'quantity' => 100, 'unit_price' => 1000],
        ]])->assertOk();
        $this->putJson("/api/markets/{$m['id']}/steps/financiere", ['complete' => true])->assertOk();

        return $this->putJson("/api/markets/{$m['id']}/steps/technique", ['technical_pieces' => ['garde'], 'complete' => true])
            ->assertOk()->assertJsonPath('current_step', 'soumission')->json();
    }

    private function bids(array $m, array $self, array $bids)
    {
        return $this->putJson("/api/markets/{$m['id']}/bids/{$m['lots'][0]['id']}", ['self' => $self, 'bids' => $bids]);
    }

    public function test_depot_de_l_offre_et_passage_au_resultat(): void
    {
        $m = $this->ready();
        $file = $this->postJson('/api/files', ['file' => UploadedFile::fake()->create('bordereau.pdf', 20, 'application/pdf')])->json('id');

        $this->putJson("/api/markets/{$m['id']}/steps/soumission", ['complete' => true])
            ->assertUnprocessable()->assertJsonValidationErrors('submitted_at');

        $r = $this->putJson("/api/markets/{$m['id']}/steps/soumission", [
            'submitted_at' => '2026-12-05 08:45', 'submission_place' => 'Secrétariat de la PRM CHU-YO', 'complete' => true,
        ])->assertOk()
            ->assertJsonPath('submitted_at', '2026-12-05 08:45')
            ->assertJsonPath('current_step', 'administratif')
            ->assertJsonPath('status', 'resultat_attendu')
            ->assertJsonPath('status_label', 'Résultat attendu');
        // Le dossier administratif ne bloque pas : le résultat est ouvert.
        $this->assertSame(['soumission' => 'done', 'administratif' => 'current', 'resultat' => 'upcoming'],
            collect($r->json('steps'))->whereIn('key', ['soumission', 'administratif', 'resultat'])->pluck('state', 'key')->all());
        $this->assertTrue(collect($r->json('steps'))->firstWhere('key', 'resultat')['open']);

        // Bordereau signé et accusé de réception : à l'étape « Dossier administratif ».
        $this->putJson("/api/markets/{$m['id']}/steps/administratif", [
            'dispatch_file_id' => $file, 'pieces_deadline' => '2026-12-08', 'complete' => true,
        ])->assertOk()
            ->assertJsonPath('dispatch_file.id', $file)
            ->assertJsonPath('pieces_deadline', '2026-12-08')
            ->assertJsonPath('current_step', 'resultat');
    }

    public function test_tableau_des_soumissionnaires_et_concurrents_crees_automatiquement(): void
    {
        $m = $this->ready();

        $r = $this->bids($m, ['amount_read' => 100000], [
            ['name' => 'SOFAMED SARL', 'amount_read' => 95000, 'amount_corrected' => 97000, 'observations' => 'Erreur de calcul corrigée'],
            ['name' => '  Pharma   Plus ', 'amount_read' => 120000],
        ])->assertOk();

        $this->assertCount(3, $r->json('bids'));
        $this->assertTrue($r->json('bids.0.is_self'));
        $this->assertSame('SOFAMED SARL', $r->json('bids.1.competitor.name'));
        $this->assertSame(97000, $r->json('bids.1.amount_corrected'));
        $this->assertSame('Pharma Plus', $r->json('bids.2.competitor.name'));
        $this->assertSame(2, $this->within($this->josa, fn () => Competitor::count()));

        // Ressaisie : le tableau du lot est remplacé ; un nom déjà connu est réutilisé.
        $this->bids($m, ['amount_read' => 100000], [['name' => 'sofamed sarl', 'amount_read' => 99000]])
            ->assertOk()->assertJsonCount(2, 'bids');
        $this->assertSame(2, $this->within($this->josa, fn () => Competitor::count()));

        $this->bids($m, ['amount_read' => 1], [['name' => '']])->assertUnprocessable();

        // Nom accentué déjà connu, saisi en majuscules : réutilisé, pas de doublon.
        $this->within($this->josa, fn () => Competitor::create(['name' => 'Faso Équipements SARL']));
        $this->bids($m, ['amount_read' => 100000], [['name' => 'FASO ÉQUIPEMENTS SARL', 'amount_read' => 1]])->assertOk();
        $this->assertSame(3, $this->within($this->josa, fn () => Competitor::count()));
    }

    public function test_historique_des_concurrents_d_un_marche_a_l_autre(): void
    {
        $first = $this->ready('Premier');
        $this->bids($first, ['amount_read' => 100000], [['name' => 'SOFAMED SARL', 'amount_read' => 90000]])->assertOk();
        $second = $this->ready('Second');
        $this->bids($second, ['amount_read' => 200000], [['name' => 'SOFAMED SARL', 'amount_read' => 230000]])->assertOk();

        $third = $this->ready('Troisième');
        $r = $this->bids($third, ['amount_read' => 50000], [['name' => 'Sofamed SARL', 'amount_read' => 52000]])->assertOk();
        $id = $r->json('bids.1.competitor.id');

        // -10 % puis +15 % : rencontré sur 2 autres marchés, écart moyen +2,5 %.
        $this->assertSame(2, $r->json("competitor_history.{$id}.markets"));
        $this->assertEquals(2.5, $r->json("competitor_history.{$id}.average_gap"));
    }

    public function test_pas_de_tableau_avant_les_offres(): void
    {
        $m = $this->actingIn($this->josa, $this->agent)->postJson('/api/markets', [
            'title' => 'x', 'contracting_authority_id' => $this->authority, 'amounts_mode' => 'HTVA',
        ])->json();
        $this->bids($m, ['amount_read' => 1], [])->assertStatus(409);
    }

    public function test_pieces_administratives_a_fournir_et_rappel(): void
    {
        $m = $this->ready();
        $this->putJson("/api/markets/{$m['id']}/steps/soumission", ['submitted_at' => '2026-12-02 08:00', 'complete' => true])->assertOk();
        $this->putJson("/api/markets/{$m['id']}/steps/administratif", ['pieces_deadline' => '2026-12-04'])->assertOk();

        $types = $this->within($this->josa, fn () => AdminPieceType::orderBy('position')->pluck('id'));
        $alert = fn () => collect($this->getJson('/api/alerts')->json('data'))->firstWhere('key', "markets.pieces.{$m['id']}");

        $this->assertSame('6 pièce(s) administrative(s) à fournir — CHU-YO', $alert()['title']);
        $this->assertSame('amber', $alert()['tone']);

        $r = $this->putJson("/api/markets/{$m['id']}/admin-pieces", ['pieces' => $types->take(5)->map(fn ($id) => ['admin_piece_type_id' => $id, 'provided_at' => '2026-12-02'])->all()])
            ->assertOk();
        $this->assertCount(6, $r->json('admin_pieces'));
        $this->assertSame('2026-12-02', $r->json('admin_pieces.0.provided_at'));
        $this->assertSame('manquante', $r->json('admin_pieces.0.company_status'));
        $this->assertStringStartsWith('1 pièce', $alert()['title']);

        Carbon::setTestNow('2026-12-05 10:00:00');
        $this->assertSame('red', $alert()['tone']);

        $this->putJson("/api/markets/{$m['id']}/admin-pieces", ['pieces' => [['admin_piece_type_id' => $types->last(), 'provided_at' => '2026-12-05']]])->assertOk();
        $this->assertNull($alert());

        $this->putJson("/api/markets/{$m['id']}/admin-pieces", ['pieces' => [['admin_piece_type_id' => $types->last(), 'provided_at' => '2026-12-09']]])
            ->assertUnprocessable();
    }

    public function test_bordereau_d_envoi_genere_avec_les_pieces_cochees(): void
    {
        $m = $this->ready();
        $this->putJson("/api/markets/{$m['id']}/steps/soumission", ['submitted_at' => '2026-12-02 08:00', 'complete' => true])->assertOk();
        $types = $this->within($this->josa, fn () => AdminPieceType::orderBy('position')->get(['id', 'code']));
        $drtss = $types->firstWhere('code', 'DRTSS');
        $asf = $types->firstWhere('code', 'ASF');

        // DRTSS retirée de l'envoi, ASF en 2 exemplaires ; une pièce retirée ne fait plus l'objet d'un rappel.
        $r = $this->putJson("/api/markets/{$m['id']}/admin-pieces", ['pieces' => [
            ['admin_piece_type_id' => $drtss->id, 'included' => false],
            ['admin_piece_type_id' => $asf->id, 'copies' => 2],
        ]])->assertOk();
        $rows = collect($r->json('admin_pieces'))->keyBy('type.code');
        $this->assertFalse($rows['DRTSS']['included']);
        $this->assertSame(2, $rows['ASF']['copies']);

        $this->putJson("/api/markets/{$m['id']}/steps/administratif", ['pieces_deadline' => '2026-12-10', 'dispatch_recipient' => 'Personne Responsable de la Commande Publique'])->assertOk();
        $alert = collect($this->getJson('/api/alerts')->json('data'))->firstWhere('key', "markets.pieces.{$m['id']}");
        $this->assertSame('5 pièce(s) administrative(s) à fournir — CHU-YO', $alert['title']);

        $doc = $this->getJson("/api/markets/{$m['id']}/documents/bordereau_envoi")->assertOk();
        $html = $doc->json('sections.0.html');
        $this->assertStringContainsString('BORDEREAU D’ENVOI DE PIÈCES ADMINISTRATIVES', $html);
        $this->assertStringContainsString('Personne Responsable de la Commande Publique', $html);
        $this->assertStringContainsString('Attestation de situation fiscale <b>(ASF)</b></td><td class="c">2', $html);
        $this->assertStringNotContainsString('DRTSS', $html);
        $this->assertStringContainsString('<table class="doc-table tight">', $html, 'le tableau est inséré tel quel');
        $this->assertSame('[tableau des pièces]', $doc->json('sections.0.letter.values.pieces_tableau'));
    }
}

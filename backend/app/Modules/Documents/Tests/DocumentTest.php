<?php

namespace App\Modules\Documents\Tests;

use App\Modules\Administrative\Models\StaffMember;
use App\Modules\Catalog\Models\ContractingAuthority;
use App\Modules\Core\Models\Structure;
use App\Modules\Core\Models\User;
use App\Modules\Core\Support\Role;
use App\Modules\Core\Tests\Concerns\ActsInStructure;
use App\Modules\Documents\Models\DocumentTemplate;
use App\Modules\Documents\Support\HtmlSanitizer;
use App\Modules\Documents\Support\NumberToWords;
use App\Modules\Settings\Models\Bank;
use App\Modules\Settings\Models\ProcedureType;
use App\Modules\Settings\Models\Salutation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DocumentTest extends TestCase
{
    use ActsInStructure, RefreshDatabase;

    private Structure $josa;

    private User $admin;

    private User $agent;

    private array $market;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');
        Carbon::setTestNow('2026-12-02 10:00:00');
        $this->josa = Structure::factory()->create([
            'name' => 'JOSA ASSISTANCE MEDICO-CHIRURGICALE SARL', 'acronym' => 'JOSA AMC', 'rccm' => 'BF-OUA-01-2025-M00666',
            'signatory_name' => 'Abdine M-H DIESSONGO', 'signatory_title' => 'Directeur Général', 'city' => 'Ouagadougou',
        ]);
        $this->admin = $this->memberOf($this->josa, Role::Admin);
        $this->agent = $this->memberOf($this->josa, Role::Agent);
        [$authority, $procedure] = $this->within($this->josa, fn () => [
            ContractingAuthority::create(['name' => 'Centre Hospitalier Régional de Dori', 'acronym' => 'CHR-DR', 'city' => 'Dori'])->id,
            ProcedureType::where('name', 'Demande de prix')->value('id'),
        ]);

        $this->market = $this->actingIn($this->josa, $this->agent)->postJson('/api/markets', [
            'title' => 'Acquisition de matériels de bureau au profit du Centre Hospitalier Régional de Dori',
            'contracting_authority_id' => $authority, 'procedure_type_id' => $procedure,
            'notice_reference' => 'N°2026-11/MS/SG/CHR-DR/DG/PRCP', 'notice_date' => '2026-07-07',
            'amounts_mode' => 'HTVA', 'bond_amount' => 300000, 'review' => 'RMP N°4441, page 89',
        ])->assertCreated()->json();

        $lot = $this->market['lots'][0]['id'];
        $this->putJson("/api/markets/{$this->market['id']}/lots/{$lot}", ['name' => 'Lot unique', 'items' => [
            ['designation' => 'Bureau Agent', 'origin' => 'Burkina Faso', 'quantity' => 10, 'unit_price' => 300000, 'delivery_time' => '45 jours',
                'delivery_earliest' => '30 jours', 'delivery_latest' => '45 jours', 'requested_spec' => 'Bureau semi-métallique'],
            ['designation' => 'Chaise visiteur agent', 'origin' => 'Burkina Faso', 'quantity' => 60, 'unit_price' => 50000, 'delivery_time' => '45 jours'],
        ]])->assertOk();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function doc(string $type, string $query = ''): array
    {
        return $this->getJson("/api/markets/{$this->market['id']}/documents/{$type}{$query}")->assertOk()->json();
    }

    public function test_montants_en_lettres(): void
    {
        $this->assertSame('dix millions six cent vingt-cinq mille', NumberToWords::convert(10625000));
        $this->assertSame('quatre-vingt mille', NumberToWords::convert(80000));
        $this->assertSame('deux cents millions', NumberToWords::convert(200000000));
        $this->assertSame('Trois cent mille', NumberToWords::capitalized(300000));
    }

    public function test_un_document_peut_etre_remplace_par_son_propre_fichier(): void
    {
        $id = $this->market['id'];
        $lot = $this->market['lots'][0]['id'];
        $file = $this->postJson('/api/files', ['file' => UploadedFile::fake()->create('lettre signee.pdf', 30, 'application/pdf')])->json('id');

        // Facture proforma : non remplaçable.
        $this->putJson("/api/markets/{$id}/documents/proforma/file", ['file_id' => $file])->assertNotFound();

        $this->putJson("/api/markets/{$id}/documents/soumission/file", ['file_id' => $file, 'scope_id' => $lot])->assertOk();
        $this->getJson("/api/markets/{$id}/documents/soumission?lot={$lot}")->assertOk()
            ->assertJsonPath('sections.0.file.id', $file)->assertJsonPath('sections.0.file.mime', 'application/pdf');
        $list = collect($this->getJson("/api/markets/{$id}/documents")->json('documents'))->keyBy('type');
        $this->assertSame([$lot], $list['soumission']['own_file']);
        $this->assertTrue($list['specifications']['replaceable']);
        $this->assertFalse($list['facture']['replaceable']);

        // Pièce technique remplacée : l'offre technique complète l'indique.
        $spec = $this->postJson('/api/files', ['file' => UploadedFile::fake()->image('specs.png')])->json('id');
        $this->putJson("/api/markets/{$id}/documents/specifications/file", ['file_id' => $spec])->assertOk();
        $this->putJson("/api/markets/{$id}/steps/financiere", ['complete' => true])->assertOk();
        $this->putJson("/api/markets/{$id}/steps/technique", ['technical_pieces' => ['garde', 'specifications']])->assertOk();
        $bundle = $this->getJson("/api/markets/{$id}/documents/offre_technique")->assertOk()->json('sections');
        $this->assertArrayNotHasKey('file', $bundle[0]);
        $this->assertSame($spec, $bundle[1]['file']['id']);

        $this->deleteJson("/api/markets/{$id}/documents/soumission/file?scope_id={$lot}")->assertOk();
        $this->getJson("/api/markets/{$id}/documents/soumission?lot={$lot}")->assertJsonMissingPath('sections.0.file');
    }

    public function test_chaque_structure_recoit_les_modeles_de_lettres(): void
    {
        $this->getJson('/api/document-templates')->assertOk()->assertJsonPath('meta.total', 9);
        $this->getJson('/api/document-templates/catalog')->assertOk()->assertJsonCount(9, 'types');
    }

    public function test_bordereau_des_prix_pour_les_fournitures(): void
    {
        $d = $this->doc('bpf');
        $html = $d['sections'][0]['html'];

        $this->assertSame('Bordereau des prix pour les fournitures', $d['title']);
        $this->assertStringContainsString('BORDEREAU DES PRIX POUR LES FOURNITURES', $html);
        $this->assertStringContainsString('Avis de demande de prix : <b>N°2026-11/MS/SG/CHR-DR/DG/PRCP du 07/07/2026</b>', $html);
        $this->assertStringContainsString('rowspan="2">45 jours</td>', $html, 'Délai identique : cellule fusionnée.');
        $this->assertStringContainsString("6\u{00A0}000\u{00A0}000", $html);                         // 10 × 300 000 + 60 × 50 000
        $this->assertStringContainsString('six millions (6', $html);
        $this->assertStringContainsString('Francs CFA Hors TVA', $html);
        $this->assertStringContainsString('<u>Lot unique</u></i></b> : <i>Acquisition de matériels', $html);

        $this->assertStringContainsString('45 jours au CHR-DR', $this->doc('bpc')['sections'][0]['html']);
        $this->assertStringContainsString('Trois cent mille', $this->doc('bpu')['sections'][0]['html']);
    }

    public function test_lettre_de_soumission_remplie_depuis_le_marche(): void
    {
        $d = $this->doc('soumission');
        $s = $d['sections'][0];

        $this->assertSame('letter', $s['kind']);
        $this->assertStringContainsString('Au Centre Hospitalier Régional de Dori (CHR-DR)', $s['html']);
        $this->assertStringContainsString('Six millions (6', $s['html']);
        $this->assertStringContainsString('Dossier de demande de prix', $s['html']);
        $this->assertStringContainsString('{{montant_lettres}}', $s['letter']['body']);
        $this->assertSame('Six millions', $s['letter']['values']['montant_lettres']);
        $this->assertFalse($s['letter']['saved']);
        $this->assertSame('JOSA AMC', $d['sign']['company']);
        $this->assertSame('02/12/2026', $d['sign']['date']);
        $this->assertNotEmpty($d['templates']);

        // Date du document choisie.
        $this->assertStringContainsString('le 20/12/2026', $this->doc('soumission', '?date=2026-12-20')['sections'][0]['html']);
    }

    public function test_demande_de_caution_avec_banque_et_formule(): void
    {
        [$bank, $salutation] = $this->within($this->josa, fn () => [Bank::first(), Salutation::where('name', 'Camarade Directeur')->first()]);
        $this->putJson("/api/markets/{$this->market['id']}/steps/caution", [
            'bank_id' => $bank->id, 'amount' => 300000, 'validity' => '120 jours', 'salutation_id' => $salutation->id,
        ])->assertOk();

        $html = $this->doc('caution')['sections'][0]['html'];
        $this->assertStringContainsString('Camarade Directeur Général<br>de '.e($bank->name), $html);
        $this->assertStringContainsString('Trois cent mille (300', $html);
        $this->assertStringContainsString('l’avis de demande de prix N°2026-11', $html);
        $this->assertStringContainsString('120 jours', $html);
    }

    public function test_un_champ_vide_reste_visible_pour_etre_complete(): void
    {
        $html = $this->doc('procuration')['sections'][0]['html'];
        $this->assertStringContainsString('<span class="missing">[signataire_cnib]</span>', $html);
    }

    public function test_lettre_modifiee_pour_le_marche_puis_remise_au_modele(): void
    {
        $url = "/api/markets/{$this->market['id']}/documents/garantie";
        $this->putJson($url, ['body' => '<p>Garantie de {{garantie_mois}} mois.</p><script>alert(1)</script><p onclick="x()">Fin</p>'])->assertOk();

        $s = $this->doc('garantie')['sections'][0];
        $this->assertTrue($s['letter']['saved']);
        $this->assertSame('<p>Garantie de {{garantie_mois}} mois.</p><p>Fin</p>', $s['letter']['body']);
        $this->assertStringContainsString('Garantie de 12 mois.', $s['html']);
        $this->getJson("/api/markets/{$this->market['id']}/documents")->assertJsonPath('documents.12.type', 'garantie')
            ->assertJsonPath('documents.12.saved', [null]);

        $this->deleteJson($url)->assertOk();
        $this->assertFalse($this->doc('garantie')['sections'][0]['letter']['saved']);
    }

    public function test_enregistrer_comme_nouveau_modele_et_choix_par_procedure(): void
    {
        $procedure = $this->within($this->josa, fn () => ProcedureType::where('name', 'Demande de prix')->value('id'));
        $this->postJson('/api/document-templates', [
            'type' => 'soumission', 'name' => 'Soumission CHR', 'procedure_type_id' => $procedure,
            'body' => '<p>Lettre spéciale {{marche_reference}}</p>', 'is_default' => true,
        ])->assertCreated()->assertJsonPath('is_default', false);   // un agent ne change pas le modèle par défaut

        $this->assertStringContainsString('Lettre spéciale N°2026-11', $this->doc('soumission')['sections'][0]['html']);

        $id = $this->within($this->josa, fn () => DocumentTemplate::where('name', 'Soumission CHR')->value('id'));
        $this->putJson("/api/document-templates/{$id}", ['name' => 'x', 'body' => '<p>x</p>'])->assertForbidden();
        $this->actingIn($this->josa, $this->admin)->putJson("/api/document-templates/{$id}", ['name' => 'Soumission CHR', 'body' => '<p>v2</p>', 'is_default' => true])
            ->assertOk()->assertJsonPath('is_default', true);
        $this->assertSame(1, $this->within($this->josa, fn () => DocumentTemplate::where('type', 'soumission')->where('is_default', true)->count()));
    }

    public function test_offres_completes_et_pieces_du_personnel(): void
    {
        $this->within($this->josa, fn () => StaffMember::create([
            'full_name' => 'KABORE Boureima', 'position' => 'Responsable technique', 'qualification' => 'Menuiserie métallique',
            'years_experience' => 15, 'birth_date' => '1979-08-21', 'birth_place' => 'Pouytenga', 'hired_at' => '2024-01-02',
        ]));

        $fin = $this->doc('offre_financiere');
        $this->assertSame(['soumission', 'bpu', 'bpf', 'bpc'], array_column($fin['sections'], 'type'));

        $this->putJson("/api/markets/{$this->market['id']}/steps/financiere", ['complete' => true])->assertOk();
        $this->putJson("/api/markets/{$this->market['id']}/steps/technique", ['technical_pieces' => ['garde', 'attestations', 'cv', 'personnel', 'fournitures']])->assertOk();
        $tech = $this->doc('offre_technique');
        $this->assertSame(['garde', 'personnel', 'fournitures', 'attestation', 'cv'], array_column($tech['sections'], 'type'));
        $this->assertStringContainsString('DOSSIER DE DEMANDE DE PRIX POUR ACQUISITION', $tech['sections'][0]['html']);
        $this->assertFalse($tech['sections'][0]['sign']);
        $this->assertStringContainsString('né(e) le 21 août 1979 à Pouytenga', $tech['sections'][3]['html']);
        $this->assertStringContainsString('30 jours', $tech['sections'][2]['html']);
        $this->assertStringContainsString('15 ANS', $tech['sections'][1]['html']);
    }

    public function test_signature_et_cachet_servis_aux_membres_seulement(): void
    {
        $this->actingIn($this->josa, $this->admin)->post('/api/structure/images/signature', [
            'image' => UploadedFile::fake()->image('signature.png', 300, 120),
        ])->assertOk()->assertJsonPath('signature_url', fn ($u) => str_starts_with($u, '/api/structure/images/signature?structure='));
        $this->post('/api/structure/images/header', ['image' => UploadedFile::fake()->image('entete.png', 1200, 200)])
            ->assertOk()->assertJsonPath('header_url', fn ($u) => str_contains($u, '/api/branding/'));

        $this->actingIn($this->josa, $this->agent)->get('/api/structure/images/signature')->assertOk();
        $this->actingIn(Structure::factory()->create())->get('/api/structure/images/signature')->assertNotFound();

        $this->actingIn($this->josa, $this->admin)->deleteJson('/api/structure/images/signature')->assertOk()->assertJsonPath('signature_url', null);
    }

    public function test_le_nettoyage_garde_la_mise_en_forme_utile(): void
    {
        $this->assertSame(
            '<p class="justify"><b>Gras</b> <u>souligné</u></p><table><tr><td colspan="2">x</td></tr></table>',
            HtmlSanitizer::clean('<p class="justify" style="color:red"><b>Gras</b> <u>souligné</u></p><table><tr><td colspan="2" onmouseover="x">x</td></tr></table><img src=x onerror=alert(1)>'),
        );
        $this->assertSame('texte <i>lien</i>', HtmlSanitizer::clean('texte <a href="javascript:x"><i>lien</i></a>'));
    }

    public function test_document_inconnu_et_isolation(): void
    {
        $this->getJson("/api/markets/{$this->market['id']}/documents/inconnu")->assertNotFound();
        $this->actingIn(Structure::factory()->create())->getJson("/api/markets/{$this->market['id']}/documents/bpf")->assertNotFound();
    }
}

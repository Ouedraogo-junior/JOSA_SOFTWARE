<?php

namespace App\Modules\Core\Tests;

use App\Modules\Core\Models\StoredFile;
use App\Modules\Core\Models\Structure;
use App\Modules\Core\Support\Role;
use App\Modules\Core\Tests\Concerns\ActsInStructure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class StructureAndFilesTest extends TestCase
{
    use ActsInStructure, RefreshDatabase;

    private Structure $josa;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');
        $this->josa = Structure::factory()->create();
    }

    public function test_l_admin_modifie_l_identite_de_la_structure(): void
    {
        $this->actingIn($this->josa)->putJson('/api/structure', [
            'name' => 'JOSA AMC', 'ifu' => '00201330S', 'signatory_name' => 'Abdine DIESSONGO', 'brand_color' => '#0B2D63',
        ])->assertOk()->assertJsonPath('ifu', '00201330S');

        $this->assertSame('Abdine DIESSONGO', $this->josa->fresh()->signatory_name);
    }

    public function test_un_agent_lit_mais_ne_modifie_pas_la_structure(): void
    {
        $this->actingIn($this->josa, Role::Agent)->getJson('/api/structure')->assertOk();
        $this->actingIn($this->josa, Role::Agent)->putJson('/api/structure', ['name' => 'X'])->assertForbidden();
    }

    public function test_une_couleur_mal_formee_est_refusee(): void
    {
        $this->actingIn($this->josa)->putJson('/api/structure', ['name' => 'JOSA', 'brand_color' => 'bleu'])
            ->assertStatus(422)->assertJsonPath('errors.brand_color.0', 'Couleur au format #RRGGBB.');
    }

    public function test_televerser_le_logo(): void
    {
        $this->actingIn($this->josa)->post('/api/structure/images/logo', [
            'image' => UploadedFile::fake()->image('logo.png', 300, 100),
        ])->assertOk()->assertJsonPath('logo_url', fn ($url) => str_contains($url, '/api/branding/'));

        Storage::disk('public')->assertExists($this->josa->fresh()->logo_path);

        // Sans connexion (aperçu, fichier Word) : servi avec la bonne empreinte, refusé sinon.
        $url = $this->josa->fresh()->imageUrl('logo');
        $this->app['auth']->forgetGuards();
        $this->get($url)->assertOk();
        $this->get(preg_replace('#/[a-f0-9]{8}$#', '/00000000', $url))->assertNotFound();
        $this->get("/api/branding/{$this->josa->id}/stamp/00000000")->assertNotFound();
    }

    public function test_televerser_puis_telecharger_un_fichier(): void
    {
        $response = $this->actingIn($this->josa, Role::Agent)->post('/api/files', [
            'file' => UploadedFile::fake()->create('recu.pdf', 120, 'application/pdf'),
        ])->assertCreated()->assertJsonPath('original_name', 'recu.pdf');

        $id = $response->json('id');
        $this->get("/api/files/{$id}")->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_le_lien_d_un_fichier_fonctionne_sans_en_tete_grace_au_parametre_structure(): void
    {
        $other = Structure::factory()->create();
        $user = $this->memberOf($this->josa, Role::Agent);
        $user->structures()->attach($other, ['role' => 'agent']);

        $file = $this->within($this->josa, fn () => StoredFile::store(UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')));

        // Utilisateur de deux structures, sans en-tête : le paramètre de l'URL suffit.
        $this->flushHeaders();
        $this->actingAs($user)->get($file->url)->assertOk();
    }

    public function test_un_fichier_d_une_autre_structure_est_introuvable(): void
    {
        $other = Structure::factory()->create();
        $file = $this->within($other, fn () => StoredFile::store(UploadedFile::fake()->create('secret.pdf', 10, 'application/pdf')));

        $this->actingIn($this->josa)->get("/api/files/{$file->id}")->assertNotFound();
    }

    public function test_un_type_de_fichier_non_autorise_est_refuse(): void
    {
        $this->actingIn($this->josa)->post('/api/files', [
            'file' => UploadedFile::fake()->create('script.exe', 10, 'application/x-msdownload'),
        ])->assertStatus(422)->assertJsonPath('errors.file.0', 'Format accepté : PDF, image (JPG, PNG), Word ou Excel.');
    }
}

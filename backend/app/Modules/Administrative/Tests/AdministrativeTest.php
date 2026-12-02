<?php

namespace App\Modules\Administrative\Tests;

use App\Modules\Administrative\Models\CompanyAdminPiece;
use App\Modules\Core\Models\StoredFile;
use App\Modules\Core\Models\Structure;
use App\Modules\Core\Support\Role;
use App\Modules\Core\Tests\Concerns\ActsInStructure;
use App\Modules\Settings\Models\AdminPieceType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdministrativeTest extends TestCase
{
    use ActsInStructure, RefreshDatabase;

    private Structure $josa;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Carbon::setTestNow('2026-12-02');
        $this->josa = Structure::factory()->create();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function type(string $code): AdminPieceType
    {
        return $this->within($this->josa, fn () => AdminPieceType::where('code', $code)->first());
    }

    public function test_l_expiration_est_calculee_avec_la_duree_de_validite(): void
    {
        $asf = $this->type('ASF'); // 90 jours

        $this->actingIn($this->josa)->postJson('/api/company-admin-pieces', [
            'admin_piece_type_id' => $asf->id, 'issued_at' => '2026-11-01',
        ])->assertCreated()
            ->assertJsonPath('expires_at', '2027-01-30')
            ->assertJsonPath('status', 'valide')
            ->assertJsonPath('type.code', 'ASF');
    }

    public function test_une_piece_sans_duree_n_expire_pas(): void
    {
        $this->actingIn($this->josa)->postJson('/api/company-admin-pieces', [
            'admin_piece_type_id' => $this->type('RCCM')->id, 'issued_at' => '2020-01-15',
        ])->assertCreated()->assertJsonPath('expires_at', null)->assertJsonPath('status', 'sans_expiration');
    }

    public function test_la_situation_des_pieces_indique_valide_bientot_expiree_et_manquante(): void
    {
        $this->within($this->josa, function () {
            $make = fn ($code, $issued, $expires) => CompanyAdminPiece::create([
                'admin_piece_type_id' => AdminPieceType::where('code', $code)->value('id'),
                'issued_at' => $issued, 'expires_at' => $expires,
            ]);
            $make('ASF', '2026-11-20', '2027-02-18');  // valide
            $make('ASC', '2026-09-10', '2026-12-09');  // expire dans 7 jours (seuil : 15)
            $make('AJE', '2026-08-01', '2026-10-30');  // expirée
        });

        $overview = collect($this->actingIn($this->josa, Role::Agent)->getJson('/api/company-admin-pieces/overview')
            ->assertOk()->json())->keyBy('type.code');

        $this->assertSame('valide', $overview['ASF']['status']);
        $this->assertSame('expire_bientot', $overview['ASC']['status']);
        $this->assertSame(7, $overview['ASC']['days_left']);
        $this->assertSame('expiree', $overview['AJE']['status']);
        $this->assertSame('manquante', $overview['CNF']['status']);
        $this->assertCount(6, $overview);
    }

    public function test_la_piece_la_plus_recente_compte(): void
    {
        $this->within($this->josa, function () {
            $id = AdminPieceType::where('code', 'ASF')->value('id');
            CompanyAdminPiece::create(['admin_piece_type_id' => $id, 'issued_at' => '2026-05-01', 'expires_at' => '2026-07-30']);
            CompanyAdminPiece::create(['admin_piece_type_id' => $id, 'issued_at' => '2026-11-25', 'expires_at' => '2027-02-23']);
        });

        $asf = collect($this->actingIn($this->josa)->getJson('/api/company-admin-pieces/overview')->json())
            ->firstWhere('type.code', 'ASF');
        $this->assertSame('valide', $asf['status']);
    }

    public function test_un_agent_consulte_mais_ne_modifie_pas_le_dossier(): void
    {
        $this->actingIn($this->josa, Role::Agent)->getJson('/api/staff')->assertOk()->assertJsonPath('meta.can_write', false);
        $this->postJson('/api/staff', ['full_name' => 'KABORÉ Boureima'])->assertForbidden();
        $this->postJson('/api/litigations', ['opponent' => 'X'])->assertForbidden();
        $this->postJson('/api/company-admin-pieces', ['admin_piece_type_id' => $this->type('ASF')->id, 'issued_at' => '2026-11-01'])
            ->assertForbidden();
    }

    public function test_ajouter_un_membre_du_personnel_avec_son_cv(): void
    {
        $file = $this->within($this->josa, fn () => StoredFile::store(UploadedFile::fake()->create('cv.pdf', 50, 'application/pdf')));

        $this->actingIn($this->josa)->postJson('/api/staff', [
            'full_name' => 'KABORÉ Boureima', 'position' => 'Responsable technique', 'years_experience' => 15,
            'birth_date' => '1979-08-21', 'cv_file_id' => $file->id,
        ])->assertCreated()
            ->assertJsonPath('birth_date', '1979-08-21')
            ->assertJsonPath('cv.original_name', 'cv.pdf');
    }

    public function test_un_fichier_d_une_autre_structure_ne_peut_pas_etre_joint(): void
    {
        $other = Structure::factory()->create();
        $file = $this->within($other, fn () => StoredFile::store(UploadedFile::fake()->create('cv.pdf', 50, 'application/pdf')));

        $this->actingIn($this->josa)->postJson('/api/staff', ['full_name' => 'X', 'cv_file_id' => $file->id])
            ->assertStatus(422)->assertJsonValidationErrors('cv_file_id');
    }

    public function test_un_type_de_piece_d_une_autre_structure_est_refuse(): void
    {
        $other = Structure::factory()->create();
        $foreignType = $this->within($other, fn () => AdminPieceType::where('code', 'ASF')->first());

        $this->actingIn($this->josa)->postJson('/api/company-admin-pieces', [
            'admin_piece_type_id' => $foreignType->id, 'issued_at' => '2026-11-01',
        ])->assertStatus(422)->assertJsonValidationErrors('admin_piece_type_id');
    }

    public function test_une_date_d_obtention_future_est_refusee(): void
    {
        $this->actingIn($this->josa)->postJson('/api/company-admin-pieces', [
            'admin_piece_type_id' => $this->type('ASF')->id, 'issued_at' => '2027-01-01',
        ])->assertStatus(422)->assertJsonPath('errors.issued_at.0', "La date d'obtention ne peut pas être dans le futur.");
    }
}

<?php

namespace App\Modules\Settings\Tests;

use App\Modules\Core\Models\Structure;
use App\Modules\Core\Support\Role;
use App\Modules\Core\Tests\Concerns\ActsInStructure;
use App\Modules\Settings\Models\Bank;
use App\Modules\Settings\Models\ExpenseCategory;
use App\Modules\Settings\Services\StructureDefaults;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SettingsTest extends TestCase
{
    use ActsInStructure, RefreshDatabase;

    private Structure $josa;

    protected function setUp(): void
    {
        parent::setUp();
        $this->josa = Structure::factory()->create();
    }

    public function test_une_nouvelle_structure_recoit_ses_listes_de_depart(): void
    {
        $this->actingIn($this->josa, Role::Agent)->getJson('/api/admin-piece-types')
            ->assertOk()
            ->assertJsonCount(6, 'data')
            ->assertJsonPath('data.0.code', 'ASF')
            ->assertJsonPath('data.4.code', 'RCCM')
            ->assertJsonPath('data.4.validity_days', null);

        $this->getJson('/api/banks')->assertJsonCount(count(StructureDefaults::BANKS), 'data');
        $this->getJson('/api/salutations')->assertJsonCount(count(StructureDefaults::SALUTATIONS), 'data')
            ->assertJsonPath('meta.can_write', false);
        $this->getJson('/api/expense-categories')->assertJsonFragment(['code' => 'caution', 'is_system' => true]);
    }

    public function test_relancer_les_valeurs_de_depart_ne_cree_pas_de_doublon(): void
    {
        app(StructureDefaults::class)->provision($this->josa);

        $this->assertSame(count(StructureDefaults::BANKS), Bank::withoutGlobalScopes()->where('structure_id', $this->josa->id)->count());
    }

    public function test_les_parametres_ont_des_valeurs_de_depart(): void
    {
        $this->actingIn($this->josa, Role::Agent)->getJson('/api/settings')
            ->assertOk()
            ->assertJsonPath('rates.vat', 18)
            ->assertJsonPath('rates.registration', 3)
            ->assertJsonPath('numbering.mode', 'yearly')
            ->assertJsonPath('documents.delivery_note_prices', false);
    }

    public function test_l_admin_modifie_une_partie_des_parametres(): void
    {
        $this->actingIn($this->josa)->putJson('/api/settings', ['rates' => ['retention' => 10]])
            ->assertOk()
            ->assertJsonPath('rates.retention', 10)
            ->assertJsonPath('rates.vat', 18);

        $this->getJson('/api/settings')->assertJsonPath('rates.retention', 10);
    }

    public function test_les_parametres_sont_propres_a_chaque_structure(): void
    {
        $other = Structure::factory()->create();
        $this->actingIn($this->josa)->putJson('/api/settings', ['rates' => ['vat' => 20]])->assertOk();

        $this->actingIn($other)->getJson('/api/settings')->assertJsonPath('rates.vat', 18);
    }

    public function test_un_taux_hors_limites_est_refuse(): void
    {
        $this->actingIn($this->josa)->putJson('/api/settings', ['rates' => ['vat' => 150]])
            ->assertStatus(422)
            ->assertJsonPath('errors', fn ($e) => isset($e['rates.vat']));
    }

    public function test_un_agent_ne_modifie_pas_les_parametres_ni_les_listes(): void
    {
        $this->actingIn($this->josa, Role::Agent)->putJson('/api/settings', ['rates' => ['vat' => 20]])->assertForbidden();
        $this->postJson('/api/banks', ['name' => 'Nouvelle banque'])->assertForbidden();
    }

    public function test_l_admin_ajoute_une_banque_unique_dans_sa_structure(): void
    {
        $this->actingIn($this->josa)->postJson('/api/banks', ['name' => 'Banque Atlantique'])->assertCreated();
        $this->postJson('/api/banks', ['name' => 'Banque Atlantique'])->assertStatus(422);

        // Une autre structure peut avoir la même banque.
        $this->actingIn(Structure::factory()->create())->postJson('/api/banks', ['name' => 'Banque Atlantique'])->assertCreated();
    }

    public function test_une_categorie_des_depenses_automatiques_ne_se_supprime_pas(): void
    {
        $caution = $this->within($this->josa, fn () => ExpenseCategory::where('code', 'caution')->first());

        $this->actingIn($this->josa)->deleteJson("/api/expense-categories/{$caution->id}")->assertStatus(422);
        $this->putJson("/api/expense-categories/{$caution->id}", ['name' => 'Frais bancaires de caution', 'active' => false])
            ->assertOk()
            ->assertJsonPath('name', 'Frais bancaires de caution')
            ->assertJsonPath('active', true);
    }

    public function test_une_categorie_libre_se_supprime(): void
    {
        $id = $this->actingIn($this->josa)->postJson('/api/expense-categories', ['name' => 'Carburant'])->json('id');

        $this->deleteJson("/api/expense-categories/{$id}")->assertOk();
    }

    public function test_ajouter_un_type_de_piece_administrative(): void
    {
        $this->actingIn($this->josa)->postJson('/api/admin-piece-types', [
            'code' => 'cnss2', 'name' => 'Autre attestation', 'validity_days' => 180,
        ])->assertCreated()->assertJsonPath('code', 'CNSS2')->assertJsonPath('position', 7);
    }
}

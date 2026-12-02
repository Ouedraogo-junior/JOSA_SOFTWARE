<?php

namespace App\Modules\Catalog\Tests;

use App\Modules\Catalog\Models\Product;
use App\Modules\Core\Models\Structure;
use App\Modules\Core\Support\Role;
use App\Modules\Core\Tests\Concerns\ActsInStructure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CatalogTest extends TestCase
{
    use ActsInStructure, RefreshDatabase;

    private Structure $josa;

    protected function setUp(): void
    {
        parent::setUp();
        $this->josa = Structure::factory()->create();
    }

    public function test_un_agent_ajoute_un_produit(): void
    {
        $this->actingIn($this->josa, Role::Agent)->postJson('/api/products', [
            'designation' => 'Chaise visiteur agent', 'category' => 'Mobilier', 'unit' => 'Unité',
            'origin_country' => 'Burkina Faso', 'reference_price' => 50000,
        ])->assertCreated()->assertJsonPath('reference_price', 50000);
    }

    public function test_la_recherche_et_le_tri(): void
    {
        $this->within($this->josa, function () {
            Product::create(['designation' => 'Savon liquide']);
            Product::create(['designation' => 'Eau de Javel']);
            Product::create(['designation' => 'Savon en poudre']);
        });

        $this->actingIn($this->josa, Role::Agent)->getJson('/api/products?q=savon')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.designation', 'Savon en poudre')
            ->assertJsonPath('meta.can_write', true);
    }

    public function test_un_produit_d_une_autre_structure_est_introuvable(): void
    {
        $other = Structure::factory()->create();
        $product = $this->within($other, fn () => Product::create(['designation' => 'Confidentiel']));

        $this->actingIn($this->josa)->getJson("/api/products/{$product->id}")->assertNotFound();
        $this->putJson("/api/products/{$product->id}", ['designation' => 'Piraté'])->assertNotFound();
        $this->getJson('/api/products')->assertJsonCount(0, 'data');
    }

    public function test_un_client_entreprise_exige_ifu_et_rccm(): void
    {
        $this->actingIn($this->josa, Role::Agent)->postJson('/api/clients', ['type' => 'entreprise', 'name' => 'Clinique'])
            ->assertStatus(422)
            ->assertJsonPath('errors.ifu.0', "L'IFU est obligatoire pour une entreprise.")
            ->assertJsonPath('errors.rccm.0', 'Le RCCM est obligatoire pour une entreprise.');

        $this->postJson('/api/clients', ['type' => 'entreprise', 'name' => 'Clinique', 'ifu' => ' 00012345a ', 'rccm' => 'bf-oua-2020-b-1'])
            ->assertCreated()
            ->assertJsonPath('ifu', '00012345A')
            ->assertJsonPath('rccm', 'BF-OUA-2020-B-1');
    }

    public function test_un_client_particulier_n_exige_pas_ifu_ni_rccm(): void
    {
        $this->actingIn($this->josa, Role::Agent)->postJson('/api/clients', ['type' => 'particulier', 'name' => 'Moussa SAWADOGO'])
            ->assertCreated();
    }

    public function test_autorites_et_concurrents(): void
    {
        $this->actingIn($this->josa, Role::Agent)->postJson('/api/authorities', [
            'name' => 'Centre Hospitalier Régional de Dori', 'acronym' => 'CHR-DR',
        ])->assertCreated();

        $this->postJson('/api/competitors', ['name' => 'Sahel Mobilier'])->assertCreated();
        $this->postJson('/api/competitors', ['name' => 'Sahel Mobilier'])->assertStatus(422);
    }

    public function test_supprimer_un_produit(): void
    {
        $id = $this->actingIn($this->josa, Role::Agent)->postJson('/api/products', ['designation' => 'Test'])->json('id');

        $this->deleteJson("/api/products/{$id}")->assertOk();
        $this->getJson("/api/products/{$id}")->assertNotFound();
    }

    public function test_les_puces_du_catalogue_listent_les_categories_utilisees(): void
    {
        $structure = Structure::factory()->create();
        $this->actingIn($structure);
        foreach ([['Savon', "Produit d'hygiène"], ['Javel', "Produit d'hygiène"], ['Lit', 'Mobilier médical']] as [$d, $c]) {
            $this->postJson('/api/products', ['designation' => $d, 'category' => $c])->assertCreated();
        }

        $this->getJson('/api/products/categories')->assertOk()
            ->assertJsonPath('used.0.name', 'Mobilier médical')
            ->assertJsonPath('used.1.products', 2)
            ->assertJsonCount(2, 'used');
        $this->getJson('/api/products?category=Mobilier médical')->assertJsonPath('meta.total', 1);
    }
}

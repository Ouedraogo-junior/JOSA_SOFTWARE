<?php

namespace App\Modules\Orders\Tests;

use App\Modules\Catalog\Models\Client;
use App\Modules\Catalog\Models\Product;
use App\Modules\Core\Models\Structure;
use App\Modules\Core\Models\User;
use App\Modules\Core\Support\Role;
use App\Modules\Core\Tests\Concerns\ActsInStructure;
use App\Modules\Expenses\Models\Expense;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Marchés privés : commande, remise, proforma, confirmation, livraisons, facture, encaissements. */
class OrderTest extends TestCase
{
    use ActsInStructure, RefreshDatabase;

    private Structure $josa;

    private User $admin;

    private User $agent;

    private int $client;

    private int $javel;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-09 10:00:00');
        $this->josa = Structure::factory()->create();
        $this->admin = $this->memberOf($this->josa, Role::Admin);
        $this->agent = $this->memberOf($this->josa, Role::Agent);
        [$this->client, $this->javel] = $this->within($this->josa, fn () => [
            Client::create(['name' => 'Clinique Les Flamboyants', 'type' => 'entreprise', 'ifu' => '00000001A', 'rccm' => 'BF-1'])->id,
            Product::create(['designation' => 'Eau de Javel', 'brand' => 'JOSA', 'packaging' => 'Bidon de 5 L', 'reference_price' => 3000])->id,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** 40 × 3 000 + 25 × 6 000 = 270 000 FCFA HTVA. */
    private function order(array $extra = []): array
    {
        return $this->actingIn($this->josa, $this->agent)->postJson('/api/orders', $extra + [
            'client_id' => $this->client, 'ordered_on' => '2026-12-05',
            'lines' => [
                ['product_id' => $this->javel, 'designation' => 'Eau de Javel', 'brand' => 'JOSA', 'unit' => 'Bidon de 5 L', 'quantity' => 40, 'unit_price' => 3000, 'delivery_time' => '15 jours'],
                ['designation' => 'Savon liquide', 'unit' => 'Bidon de 5 L', 'quantity' => 25, 'unit_price' => 6000],
            ],
        ])->assertCreated()->json();
    }

    public function test_remise_en_pourcentage_ou_en_montant_et_tva(): void
    {
        $o = $this->order(['discount_type' => 'percent', 'discount_value' => 5]);
        $this->assertSame(['subtotal' => 270000, 'discount' => 13500, 'ht' => 256500, 'total' => 256500],
            array_intersect_key($o['amounts'], array_flip(['subtotal', 'discount', 'ht', 'total'])));
        $this->assertSame('brouillon', $o['status']);

        // Remise en montant : saisie directe ; le taux est indiqué.
        $this->putJson("/api/orders/{$o['id']}", ['discount_type' => 'amount', 'discount_value' => 20000, 'amounts_mode' => 'TTC'])->assertOk()
            ->assertJsonPath('amounts.discount', 20000)->assertJsonPath('amounts.ht', 250000)->assertJsonPath('amounts.vat', 45000)
            ->assertJsonPath('amounts.total', 295000)->assertJsonPath('amounts.discount_rate', 7.41);

        $this->putJson("/api/orders/{$o['id']}", ['discount_type' => 'percent', 'discount_value' => 120])->assertUnprocessable()
            ->assertJsonValidationErrors(['discount_value']);
        $this->putJson("/api/orders/{$o['id']}", ['discount_type' => null])->assertOk()->assertJsonPath('discount_value', null)
            ->assertJsonPath('amounts.discount', 0);
    }

    public function test_parcours_complet_jusqu_au_paiement(): void
    {
        $o = $this->order();
        $this->postJson("/api/orders/{$o['id']}/proforma")->assertOk()->assertJsonPath('proforma_number', 'PF-2026-001')->assertJsonPath('status', 'devis');
        $html = $this->getJson("/api/orders/{$o['id']}/documents/proforma")->assertOk()->json('sections.0.html');
        $this->assertStringContainsString('Eau de Javel — marque JOSA', $html);
        $this->assertStringContainsString('<td class="c">15 jours</td>', $html);
        $this->assertStringContainsString('deux cent soixante-dix mille', $html);

        // Livrer avant confirmation : refusé.
        $lines = array_column($o['lines'], 'id');
        $this->postJson("/api/orders/{$o['id']}/deliveries", ['delivered_on' => '2026-12-08', 'lines' => [['item_id' => $lines[0], 'quantity' => 10]]])->assertStatus(409);
        $this->postJson("/api/orders/{$o['id']}/confirm", ['confirmed_on' => '2026-12-06', 'client_reference' => 'BC-118'])->assertOk()
            ->assertJsonPath('status', 'commandee');

        // Livraison partielle, puis le reste ; le surplus est refusé.
        $this->postJson("/api/orders/{$o['id']}/deliveries", ['delivered_on' => '2026-12-07', 'lines' => [['item_id' => $lines[0], 'quantity' => 41]]])
            ->assertUnprocessable()->assertJsonValidationErrors(['lines.0.quantity']);
        $this->postJson("/api/orders/{$o['id']}/deliveries", ['delivered_on' => '2026-12-07', 'lines' => [['item_id' => $lines[0], 'quantity' => 40], ['item_id' => $lines[1], 'quantity' => 10]]])
            ->assertOk()->assertJsonPath('deliveries.0.number', 'BL-2026-001')->assertJsonPath('status', 'commandee')->assertJsonPath('lines_locked', true);
        $this->putJson("/api/orders/{$o['id']}", ['lines' => []])->assertUnprocessable()->assertJsonValidationErrors(['lines']);
        $d2 = $this->postJson("/api/orders/{$o['id']}/deliveries", ['delivered_on' => '2026-12-08', 'receiver' => 'Mme Ouédraogo', 'lines' => [['item_id' => $lines[1], 'quantity' => 15]]])
            ->assertOk()->assertJsonPath('status', 'livree')->assertJsonPath('fully_delivered', true)->json('delivery_id');
        $bl = $this->getJson("/api/orders/{$o['id']}/documents/livraison?delivery={$d2}")->assertOk()->json('sections.0.html');
        $this->assertStringContainsString('BL-2026-002', $bl);
        $this->assertStringContainsString('Mme Ouédraogo', $bl);

        // Facture, encaissements partiels validés par l'administrateur.
        $this->postJson("/api/orders/{$o['id']}/invoice")->assertOk()->assertJsonPath('invoice_number', 'FAC-2026-001')->assertJsonPath('status', 'facturee');
        $r1 = $this->postJson("/api/orders/{$o['id']}/receipts", ['received_on' => '2026-12-09', 'amount' => 200000, 'mode' => 'Chèque'])->assertOk()
            ->assertJsonPath('settlement.pending', 200000)->json('receipts.0.id');
        $this->postJson("/api/orders/{$o['id']}/receipts/{$r1}/validate")->assertForbidden();

        $this->actingIn($this->josa, $this->admin);
        $this->postJson("/api/orders/{$o['id']}/receipts/{$r1}/validate")->assertOk()->assertJsonPath('settlement.remaining', 70000)->assertJsonPath('status', 'facturee');
        $r2 = $this->postJson("/api/orders/{$o['id']}/receipts", ['received_on' => '2026-12-09', 'amount' => 70000, 'mode' => 'Espèces'])->json('receipts.1.id');
        $this->postJson("/api/orders/{$o['id']}/receipts/{$r2}/validate")->assertOk()->assertJsonPath('status', 'payee')->assertJsonPath('status_label', 'Payée')
            ->assertJsonPath('margin.receipts', 270000)->assertJsonPath('client.ifu', '00000001A');

        $this->postJson("/api/orders/{$o['id']}/cancel")->assertStatus(409);
        $this->getJson('/api/orders?status=payee')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.client.name', 'Clinique Les Flamboyants');
    }

    public function test_commande_exterieure_cree_les_depenses_et_alimente_la_marge(): void
    {
        $o = $this->order(['order_type' => 'exterieure', 'external' => [
            'supplier' => ['name' => 'Supermax Healthcare', 'country' => 'Malaisie', 'amount' => 150000],
            'transport' => ['mode' => 'Avion', 'amount' => 40000],
        ]]);
        $this->assertSame(150000, $o['auto_expenses']['marchandises']['amount']);
        $this->assertSame(Expense::PENDING, $o['auto_expenses']['transport']['status']);

        // La commande est proposée comme « marché concerné » des dépenses.
        $subjects = collect($this->getJson('/api/expenses/subjects')->assertOk()->json('data'))->pluck('label')->implode(' | ');
        $this->assertStringContainsString('Commande Clinique Les Flamboyants', $subjects);

        $this->putJson("/api/orders/{$o['id']}", ['order_type' => 'locale'])->assertOk();
        $this->assertSame(0, $this->within($this->josa, fn () => Expense::where('subject_type', 'order')->count()));
    }

    public function test_annulation_suppression_et_isolation(): void
    {
        $o = $this->order();
        $this->postJson("/api/orders/{$o['id']}/cancel", ['reason' => 'Client parti chez un concurrent'])->assertOk()->assertJsonPath('status', 'annulee');
        $this->putJson("/api/orders/{$o['id']}", ['notes' => 'x'])->assertStatus(409);
        $this->deleteJson("/api/orders/{$o['id']}/cancel")->assertOk()->assertJsonPath('status', 'brouillon');
        $this->deleteJson("/api/orders/{$o['id']}")->assertForbidden();

        $this->actingIn(Structure::factory()->create())->getJson("/api/orders/{$o['id']}")->assertNotFound();
        $this->actingIn($this->josa, $this->admin)->deleteJson("/api/orders/{$o['id']}")->assertOk();
    }
}

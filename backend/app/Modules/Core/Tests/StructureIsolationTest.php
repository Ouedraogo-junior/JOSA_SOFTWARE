<?php

namespace App\Modules\Core\Tests;

use App\Modules\Core\Concerns\BelongsToStructure;
use App\Modules\Core\Models\Structure;
use App\Modules\Core\Models\User;
use App\Modules\Core\Support\CurrentStructure;
use App\Modules\Core\Support\Role;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Modèle de test : représente n'importe quelle donnée métier (marché, dépense…). */
class IsolationItem extends Model
{
    use BelongsToStructure;

    protected $table = 'isolation_items';

    protected $fillable = ['label'];
}

/**
 * Garantit que les données d'une structure ne sont jamais visibles depuis une autre.
 * Les modules métier hériteront de cette garantie via le trait BelongsToStructure.
 */
class StructureIsolationTest extends TestCase
{
    use RefreshDatabase;

    private Structure $josa;

    private Structure $other;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('isolation_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('structure_id');
            $t->string('label');
            $t->timestamps();
        });

        Route::middleware(['api', 'auth:sanctum', 'structure'])->prefix('api')->group(function () {
            Route::get('/_test/items', fn () => IsolationItem::orderBy('label')->pluck('label'));
            Route::post('/_test/items', fn () => IsolationItem::create(['label' => request('label')]));
            Route::get('/_test/items/{id}', fn ($id) => IsolationItem::findOrFail($id));
            Route::get('/_test/admin', fn () => 'ok')->middleware('structure.role:admin');
        });

        $this->josa = Structure::factory()->create();
        $this->other = Structure::factory()->create();

        IsolationItem::unguarded(function () {
            IsolationItem::create(['structure_id' => $this->josa->id, 'label' => 'Marché CHR Dori']);
            IsolationItem::create(['structure_id' => $this->other->id, 'label' => 'Marché confidentiel']);
        });
    }

    public function test_une_liste_ne_montre_que_la_structure_active(): void
    {
        $user = User::factory()->in($this->josa)->create();

        $this->actingAs($user)->getJson('/api/_test/items')
            ->assertOk()
            ->assertExactJson(['Marché CHR Dori']);
    }

    public function test_un_enregistrement_dune_autre_structure_est_introuvable(): void
    {
        $user = User::factory()->in($this->josa)->create();
        $foreign = IsolationItem::withoutGlobalScopes()->where('structure_id', $this->other->id)->first();

        $this->actingAs($user)->getJson("/api/_test/items/{$foreign->id}")->assertNotFound();
    }

    public function test_la_creation_rattache_a_la_structure_active(): void
    {
        $user = User::factory()->in($this->josa)->in($this->other)->create();

        $this->actingAs($user)->withHeader('X-Structure-Id', (string) $this->other->id)
            ->postJson('/api/_test/items', ['label' => 'Nouveau'])
            ->assertCreated()
            ->assertJsonPath('structure_id', $this->other->id);
    }

    public function test_un_meme_utilisateur_voit_des_donnees_differentes_selon_la_structure(): void
    {
        $user = User::factory()->in($this->josa)->in($this->other)->create();

        $this->actingAs($user)->withHeader('X-Structure-Id', (string) $this->josa->id)
            ->getJson('/api/_test/items')->assertExactJson(['Marché CHR Dori']);

        app(CurrentStructure::class)->clear();

        $this->actingAs($user)->withHeader('X-Structure-Id', (string) $this->other->id)
            ->getJson('/api/_test/items')->assertExactJson(['Marché confidentiel']);
    }

    public function test_creer_sans_structure_active_est_impossible(): void
    {
        $this->expectException(\LogicException::class);

        IsolationItem::create(['label' => 'Orphelin']);
    }

    public function test_un_enregistrement_ne_change_pas_de_structure(): void
    {
        app(CurrentStructure::class)->set($this->josa, Role::Admin);
        $item = IsolationItem::first();

        $this->expectException(\LogicException::class);

        $item->structure_id = $this->other->id;
        $item->save();
    }

    public function test_les_actions_admin_sont_refusees_aux_agents(): void
    {
        $agent = User::factory()->in($this->josa, Role::Agent)->create();
        $admin = User::factory()->in($this->josa, Role::Admin)->create();

        $this->actingAs($agent)->getJson('/api/_test/admin')->assertForbidden();
        app(CurrentStructure::class)->clear();
        $this->actingAs($admin)->getJson('/api/_test/admin')->assertOk();
    }

    public function test_le_role_depend_de_la_structure(): void
    {
        // Administrateur chez JOSA, simple agent dans l'autre structure.
        $user = User::factory()->in($this->josa, Role::Admin)->in($this->other, Role::Agent)->create();

        $this->actingAs($user)->withHeader('X-Structure-Id', (string) $this->other->id)
            ->getJson('/api/_test/admin')->assertForbidden();
    }
}

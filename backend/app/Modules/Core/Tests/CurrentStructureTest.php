<?php

namespace App\Modules\Core\Tests;

use App\Modules\Core\Models\Structure;
use App\Modules\Core\Models\User;
use App\Modules\Core\Support\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CurrentStructureTest extends TestCase
{
    use RefreshDatabase;

    public function test_la_seule_structure_est_choisie_par_defaut(): void
    {
        $s = Structure::factory()->create();
        $user = User::factory()->in($s, Role::Agent)->create();

        $this->actingAs($user)->getJson('/api/structure')
            ->assertOk()
            ->assertJsonPath('id', $s->id)
            ->assertJsonPath('role', 'agent');
    }

    public function test_avec_plusieurs_structures_il_faut_en_choisir_une(): void
    {
        $a = Structure::factory()->create();
        $b = Structure::factory()->create();
        $user = User::factory()->in($a, Role::Admin)->in($b, Role::Agent)->create();

        $this->actingAs($user)->getJson('/api/structure')->assertStatus(409);

        $this->actingAs($user)->withHeader('X-Structure-Id', (string) $b->id)
            ->getJson('/api/structure')
            ->assertOk()
            ->assertJsonPath('id', $b->id)
            ->assertJsonPath('role', 'agent');
    }

    public function test_une_structure_non_rattachee_est_refusee(): void
    {
        $mine = Structure::factory()->create();
        $other = Structure::factory()->create();
        $user = User::factory()->in($mine)->create();

        $this->actingAs($user)->withHeader('X-Structure-Id', (string) $other->id)
            ->getJson('/api/structure')
            ->assertForbidden();
    }

    public function test_une_structure_desactivee_est_refusee(): void
    {
        $s = Structure::factory()->create(['active' => false]);
        $user = User::factory()->in($s, Role::Admin)->create();

        $this->actingAs($user)->withHeader('X-Structure-Id', (string) $s->id)
            ->getJson('/api/structure')
            ->assertForbidden();
    }
}

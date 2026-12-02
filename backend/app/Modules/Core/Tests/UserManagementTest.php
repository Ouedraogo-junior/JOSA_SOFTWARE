<?php

namespace App\Modules\Core\Tests;

use App\Modules\Core\Models\Structure;
use App\Modules\Core\Models\User;
use App\Modules\Core\Support\Role;
use App\Modules\Core\Tests\Concerns\ActsInStructure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use ActsInStructure, RefreshDatabase;

    private Structure $josa;

    protected function setUp(): void
    {
        parent::setUp();
        $this->josa = Structure::factory()->create();
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Aïcha SAWADOGO', 'username' => 'aicha', 'password' => 'secret12', 'role' => 'agent',
        ], $overrides);
    }

    public function test_l_admin_cree_un_utilisateur_avec_un_pseudo_sans_email(): void
    {
        $this->actingIn($this->josa)->postJson('/api/users', $this->payload(['username' => 'Aicha']))
            ->assertCreated()
            ->assertJsonPath('username', 'aicha')
            ->assertJsonPath('email', null)
            ->assertJsonPath('role', 'agent');

        $this->assertSame(Role::Agent, User::where('username', 'aicha')->first()->roleIn($this->josa));
    }

    public function test_le_nouvel_utilisateur_peut_se_connecter_avec_son_pseudo(): void
    {
        $this->actingIn($this->josa)->postJson('/api/users', $this->payload())->assertCreated();
        auth()->forgetGuards();
        $this->flushHeaders();

        $this->withHeaders(['Referer' => 'http://localhost'])
            ->postJson('/api/login', ['login' => 'aicha', 'password' => 'secret12'])
            ->assertOk();
    }

    public function test_un_pseudo_deja_pris_est_refuse_quelle_que_soit_la_casse(): void
    {
        User::factory()->create(['username' => 'aicha']);

        $this->actingIn($this->josa)->postJson('/api/users', $this->payload(['username' => 'AICHA']))
            ->assertStatus(422)
            ->assertJsonPath('errors.username.0', 'Ce pseudo est déjà utilisé. Choisissez-en un autre.');
    }

    public function test_un_pseudo_avec_espace_est_refuse(): void
    {
        $this->actingIn($this->josa)->postJson('/api/users', $this->payload(['username' => 'aicha s']))
            ->assertStatus(422)
            ->assertJsonValidationErrors('username');
    }

    public function test_un_agent_ne_gere_pas_les_utilisateurs(): void
    {
        $this->actingIn($this->josa, Role::Agent)->getJson('/api/users')->assertForbidden();
        $this->actingIn($this->josa, Role::Agent)->postJson('/api/users', $this->payload())->assertForbidden();
    }

    public function test_la_liste_ne_montre_que_les_membres_de_la_structure(): void
    {
        $other = Structure::factory()->create();
        $this->memberOf($other, Role::Agent);
        $admin = $this->memberOf($this->josa);

        $this->actingIn($this->josa, $admin)->getJson('/api/users')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.is_me', true);
    }

    public function test_l_admin_change_le_role_et_le_mot_de_passe(): void
    {
        $agent = $this->memberOf($this->josa, Role::Agent);

        $this->actingIn($this->josa)->putJson("/api/users/{$agent->id}", [
            'name' => $agent->name, 'username' => $agent->username, 'role' => 'admin', 'password' => 'nouveau1',
        ])->assertOk()->assertJsonPath('role', 'admin');

        $this->assertTrue(password_verify('nouveau1', $agent->fresh()->password));
    }

    public function test_l_admin_ne_peut_pas_se_retirer_son_propre_role(): void
    {
        $admin = $this->memberOf($this->josa);

        $this->actingIn($this->josa, $admin)->putJson("/api/users/{$admin->id}", [
            'name' => $admin->name, 'username' => $admin->username, 'role' => 'agent',
        ])->assertStatus(422);

        $this->actingIn($this->josa, $admin)->deleteJson("/api/users/{$admin->id}")->assertStatus(422);
    }

    public function test_retirer_un_utilisateur_ne_supprime_que_son_acces_a_la_structure(): void
    {
        $other = Structure::factory()->create();
        $user = User::factory()->in($this->josa)->in($other)->create();

        $this->actingIn($this->josa)->deleteJson("/api/users/{$user->id}")->assertOk();

        $this->assertNull($user->roleIn($this->josa));
        $this->assertNotNull($user->roleIn($other));
    }

    public function test_un_utilisateur_d_une_autre_structure_est_introuvable(): void
    {
        $stranger = $this->memberOf(Structure::factory()->create(), Role::Agent);

        $this->actingIn($this->josa)->getJson("/api/users/{$stranger->id}")->assertNotFound();
        $this->actingIn($this->josa)->deleteJson("/api/users/{$stranger->id}")->assertNotFound();
    }

    public function test_chacun_change_son_mot_de_passe(): void
    {
        $agent = $this->memberOf($this->josa, Role::Agent);

        $this->actingAs($agent)->putJson('/api/me/password', [
            'current_password' => 'faux', 'password' => 'nouveau1', 'password_confirmation' => 'nouveau1',
        ])->assertStatus(422)->assertJsonPath('errors.current_password.0', 'Le mot de passe actuel est incorrect.');

        $this->actingAs($agent)->putJson('/api/me/password', [
            'current_password' => 'password', 'password' => 'nouveau1', 'password_confirmation' => 'nouveau1',
        ])->assertOk();
    }
}

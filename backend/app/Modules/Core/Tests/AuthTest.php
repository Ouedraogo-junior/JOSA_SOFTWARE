<?php

namespace App\Modules\Core\Tests;

use App\Modules\Core\Models\Structure;
use App\Modules\Core\Models\User;
use App\Modules\Core\Support\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    private function spa(): static
    {
        // Simule l'interface React : même origine que l'API pour les cookies Sanctum.
        return $this->withHeaders(['Referer' => 'http://localhost', 'Accept' => 'application/json']);
    }

    public function test_un_utilisateur_se_connecte_et_recoit_ses_structures(): void
    {
        $structure = Structure::factory()->create(['name' => 'JOSA AMC']);
        User::factory()->in($structure, Role::Admin)->create(['email' => 'admin@josa.bf']);

        $this->spa()->postJson('/api/login', ['email' => 'admin@josa.bf', 'password' => 'password'])
            ->assertOk()
            ->assertJsonPath('user.email', 'admin@josa.bf')
            ->assertJsonPath('structures.0.name', 'JOSA AMC')
            ->assertJsonPath('structures.0.role', 'admin');

        $this->assertAuthenticated('web');
    }

    public function test_un_mauvais_mot_de_passe_est_refuse_avec_un_message_en_francais(): void
    {
        User::factory()->create(['email' => 'agent@josa.bf']);

        $this->spa()->postJson('/api/login', ['email' => 'agent@josa.bf', 'password' => 'faux'])
            ->assertStatus(422)
            ->assertJsonPath('errors.email.0', 'Adresse e-mail ou mot de passe incorrect.');

        $this->assertGuest('web');
    }

    public function test_un_compte_desactive_ne_peut_pas_se_connecter(): void
    {
        User::factory()->create(['email' => 'ancien@josa.bf', 'active' => false]);

        $this->spa()->postJson('/api/login', ['email' => 'ancien@josa.bf', 'password' => 'password'])
            ->assertStatus(422);
    }

    public function test_les_tentatives_sont_limitees(): void
    {
        User::factory()->create(['email' => 'agent@josa.bf']);

        foreach (range(1, 5) as $_) {
            $this->spa()->postJson('/api/login', ['email' => 'agent@josa.bf', 'password' => 'faux']);
        }

        $this->spa()->postJson('/api/login', ['email' => 'agent@josa.bf', 'password' => 'password'])
            ->assertStatus(422)
            ->assertJsonPath('errors.email.0', fn ($m) => str_starts_with($m, 'Trop de tentatives'));
    }

    public function test_me_exige_une_connexion(): void
    {
        $this->getJson('/api/me')->assertUnauthorized();
    }

    public function test_deconnexion(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user, 'web')->spa()->postJson('/api/logout')->assertOk();
        $this->assertGuest('web');
    }
}

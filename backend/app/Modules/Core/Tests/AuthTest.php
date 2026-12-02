<?php

namespace App\Modules\Core\Tests;

use App\Modules\Core\Models\Structure;
use App\Modules\Core\Models\User;
use App\Modules\Core\Support\Role;
use Illuminate\Database\UniqueConstraintViolationException;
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

    private function login(string $login, string $password = 'password')
    {
        return $this->spa()->postJson('/api/login', ['login' => $login, 'password' => $password]);
    }

    public function test_connexion_avec_le_pseudo(): void
    {
        $structure = Structure::factory()->create(['name' => 'JOSA AMC']);
        User::factory()->in($structure, Role::Admin)->create(['username' => 'abdine']);

        $this->login('abdine')
            ->assertOk()
            ->assertJsonPath('user.username', 'abdine')
            ->assertJsonPath('structures.0.name', 'JOSA AMC')
            ->assertJsonPath('structures.0.role', 'admin');

        $this->assertAuthenticated('web');
    }

    public function test_connexion_avec_l_email(): void
    {
        User::factory()->create(['username' => 'abdine', 'email' => 'admin@josa.bf']);

        $this->login('admin@josa.bf')->assertOk()->assertJsonPath('user.username', 'abdine');
    }

    public function test_majuscules_et_espaces_sont_ignores(): void
    {
        User::factory()->create(['username' => 'Mariam', 'email' => 'Mariam@JOSA.bf']);

        $this->assertSame('mariam', User::first()->username);
        $this->login('  MARIAM ')->assertOk();
        $this->assertAuthenticated('web');
    }

    public function test_un_compte_sans_email_peut_se_connecter(): void
    {
        User::factory()->create(['username' => 'aicha', 'email' => null]);

        $this->login('aicha')->assertOk()->assertJsonPath('user.email', null);
    }

    public function test_un_mauvais_mot_de_passe_est_refuse_avec_un_message_en_francais(): void
    {
        User::factory()->create(['username' => 'mariam']);

        $this->login('mariam', 'faux')
            ->assertStatus(422)
            ->assertJsonPath('errors.login.0', 'Identifiant ou mot de passe incorrect.');

        $this->assertGuest('web');
    }

    public function test_un_pseudo_inconnu_donne_le_meme_message(): void
    {
        $this->login('inconnu')
            ->assertStatus(422)
            ->assertJsonPath('errors.login.0', 'Identifiant ou mot de passe incorrect.');
    }

    public function test_l_identifiant_est_obligatoire(): void
    {
        $this->spa()->postJson('/api/login', ['password' => 'password'])
            ->assertStatus(422)
            ->assertJsonPath('errors.login.0', 'Saisissez votre pseudo ou votre adresse e-mail.');
    }

    public function test_un_compte_desactive_ne_peut_pas_se_connecter(): void
    {
        User::factory()->create(['username' => 'ancien', 'active' => false]);

        $this->login('ancien')->assertStatus(422);
        $this->assertGuest('web');
    }

    public function test_les_tentatives_sont_limitees(): void
    {
        User::factory()->create(['username' => 'mariam']);

        foreach (range(1, 5) as $_) {
            $this->login('mariam', 'faux');
        }

        $this->login('mariam')
            ->assertStatus(422)
            ->assertJsonPath('errors.login.0', fn ($m) => str_starts_with($m, 'Trop de tentatives'));
    }

    public function test_le_pseudo_est_unique(): void
    {
        User::factory()->create(['username' => 'mariam']);

        $this->expectException(UniqueConstraintViolationException::class);
        User::factory()->create(['username' => 'MARIAM']);
    }

    public function test_me_exige_une_connexion(): void
    {
        $this->getJson('/api/me')->assertUnauthorized();
    }

    public function test_un_lien_api_ouvert_sans_connexion_renvoie_401_et_non_une_erreur(): void
    {
        // Lien ouvert dans un nouvel onglet : pas d'en-tête Accept JSON.
        $this->get('/api/files/1?structure=1')->assertUnauthorized();
    }

    public function test_deconnexion(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user, 'web')->spa()->postJson('/api/logout')->assertOk();
        $this->assertGuest('web');
    }
}

<?php

namespace App\Modules\Platform\Tests;

use App\Modules\Administrative\Models\StaffMember;
use App\Modules\Catalog\Models\ContractingAuthority;
use App\Modules\Catalog\Models\Product;
use App\Modules\Core\Models\Structure;
use App\Modules\Core\Models\User;
use App\Modules\Core\Support\Role;
use App\Modules\Core\Tests\Concerns\ActsInStructure;
use App\Modules\Documents\Models\DocumentTemplate;
use App\Modules\Expenses\Models\Expense;
use App\Modules\Markets\Models\Market;
use App\Modules\Orders\Models\Order;
use App\Modules\Settings\Models\AdminPieceType;
use App\Modules\Settings\Models\Bank;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Espace Superadmin : structures, premier administrateur, comptes, accès du support. */
class PlatformTest extends TestCase
{
    use ActsInStructure, RefreshDatabase;

    private User $super;

    private Structure $josa;

    protected function setUp(): void
    {
        parent::setUp();
        $this->super = User::factory()->create(['username' => 'fasodev', 'is_platform_admin' => true]);
        $this->josa = Structure::factory()->create(['name' => 'JOSA AMC']);
    }

    public function test_reserve_au_superadmin(): void
    {
        $admin = $this->memberOf($this->josa, Role::Admin);
        $this->actingAs($admin)->getJson('/api/admin/structures')->assertForbidden();
        $this->artisan('app:superadmin', ['username' => 'equipe', '--name' => 'Équipe FasoDev', '--password' => 'secret123'])->assertSuccessful();
        $this->assertTrue(User::where('username', 'equipe')->value('is_platform_admin'));
    }

    public function test_creer_une_structure_et_son_administrateur(): void
    {
        $res = $this->actingAs($this->super)->postJson('/api/admin/structures', [
            'name' => 'Sahel Médical SARL', 'acronym' => 'SMS', 'city' => 'Bobo-Dioulasso', 'brand_color' => '#1E6B4F',
            'admin' => ['name' => 'Awa TRAORÉ', 'username' => 'Awa.T'],
        ])->assertCreated()->assertJsonPath('admin.username', 'awa.t')->json();
        $this->assertMatchesRegularExpression('/^[A-Z][a-z]{3}-\d{4}-[a-z]{4}$/', $res['temporary_password']);

        // Listes de départ posées ; l'administrateur doit changer son mot de passe.
        $structure = Structure::find($res['structure']['id']);
        $this->assertGreaterThan(0, $this->within($structure, fn () => Bank::count()));
        $admin = User::where('username', 'awa.t')->first();
        $this->assertTrue($admin->must_change_password);
        $this->assertSame(Role::Admin, $admin->roleIn($structure));

        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Referer' => 'http://localhost'])->postJson('/api/login', ['login' => 'awa.t', 'password' => $res['temporary_password']])->assertOk()
            ->assertJsonPath('user.must_change_password', true)->assertJsonPath('structures.0.name', 'Sahel Médical SARL');

        $this->actingAs($this->super)->postJson('/api/admin/structures', ['name' => 'X', 'admin' => ['name' => 'Y', 'username' => 'awa.t']])
            ->assertUnprocessable()->assertJsonValidationErrors(['admin.username']);
        $list = collect($this->getJson('/api/admin/structures')->assertOk()->json('data'));
        $this->assertSame(1, $list->firstWhere('acronym', 'SMS')['users']);
    }

    public function test_suspendre_une_structure_et_reinitialiser_un_mot_de_passe(): void
    {
        $agent = $this->memberOf($this->josa, Role::Agent);
        $this->actingAs($this->super)->putJson("/api/admin/structures/{$this->josa->id}", ['active' => false])->assertOk();
        $this->actingAs($agent)->getJson('/api/markets', ['X-Structure-Id' => $this->josa->id])->assertForbidden();

        $pwd = $this->actingAs($this->super)->postJson("/api/admin/users/{$agent->id}/reset-password")->assertOk()->json('temporary_password');
        $this->assertTrue($agent->fresh()->must_change_password);
        $this->putJson("/api/admin/users/{$agent->id}", ['active' => false])->assertOk();
        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Referer' => 'http://localhost'])->postJson('/api/login', ['login' => $agent->username, 'password' => $pwd])->assertUnprocessable();
    }

    public function test_entrer_dans_une_structure_pour_le_support(): void
    {
        $admin = $this->memberOf($this->josa, Role::Admin);
        $headers = ['X-Structure-Id' => $this->josa->id];

        // Sans accès ouvert : refusé. Avec un motif : accès administrateur, visible dans la session.
        $this->actingAs($this->super)->getJson('/api/markets', $headers)->assertForbidden();
        $this->postJson("/api/admin/structures/{$this->josa->id}/support", ['reason' => 'x'])->assertUnprocessable();
        $this->postJson("/api/admin/structures/{$this->josa->id}/support", ['reason' => "Aide à la saisie de l'offre financière"])->assertOk();
        $this->getJson('/api/me')->assertJsonPath('structures.0.support', true)->assertJsonPath('structures.0.role', 'admin');
        $this->getJson('/api/markets', $headers)->assertOk();
        $this->getJson('/api/settings', $headers)->assertOk();

        // La structure voit l'accès dans son journal.
        $this->actingAs($admin)->getJson('/api/support-sessions', $headers)->assertOk()
            ->assertJsonPath('data.0.reason', "Aide à la saisie de l'offre financière")->assertJsonPath('data.0.open', true);

        // Fermé par le Superadmin, ou expiré au bout de 8 heures.
        $this->actingAs($this->super)->deleteJson("/api/admin/structures/{$this->josa->id}/support")->assertOk();
        $this->getJson('/api/markets', $headers)->assertForbidden();
        $this->postJson("/api/admin/structures/{$this->josa->id}/support", ['reason' => 'Nouvelle demande du client'])->assertOk();
        Carbon::setTestNow(now()->addHours(9));
        $this->getJson('/api/markets', $headers)->assertForbidden();
        Carbon::setTestNow();
        $this->assertCount(2, $this->getJson('/api/admin/support')->json('data'));
    }

    public function test_installer_josa_sans_donnees_de_demonstration(): void
    {
        Storage::fake('public');
        $this->josa->delete();
        $this->artisan('app:josa')->expectsOutputToContain('Mot de passe provisoire')->assertSuccessful();

        $josa = Structure::where('acronym', 'JOSA AMC')->sole();
        Storage::disk('public')->assertExists([$josa->header_path, $josa->footer_path]);
        $admin = User::where('username', 'abdine')->sole();
        $this->assertTrue($admin->must_change_password);
        $this->assertSame(Role::Admin, $admin->roleIn($josa));
        $this->within($josa, function () {
            $this->assertSame(['CNF', 'RCCM', 'ASF', 'AJE', 'ASC', 'ASMP'], AdminPieceType::orderBy('position')->limit(6)->pluck('code')->all());
            $this->assertSame('Attestation de Non Engagement au Trésor', AdminPieceType::where('code', 'AJE')->value('name'));
            $this->assertSame(5, ContractingAuthority::count());
            $this->assertSame(9, DocumentTemplate::count());
            foreach ([Market::class, Order::class, Expense::class, StaffMember::class, Product::class] as $model) {
                $this->assertSame(0, $model::count(), $model);
            }
        });

        // Relancée : ne crée rien de plus.
        $this->artisan('app:josa')->assertSuccessful();
        $this->assertSame(1, Structure::where('acronym', 'JOSA AMC')->count());
    }
}

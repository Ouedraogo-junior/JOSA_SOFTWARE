<?php

namespace App\Modules\Platform\Http\Controllers;

use App\Modules\Core\Models\Structure;
use App\Modules\Core\Models\SupportSession;
use App\Modules\Core\Models\User;
use App\Modules\Core\Support\Role;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Espace Superadmin (FasoDev) : structures et leur premier administrateur, comptes de toutes les structures,
 * accès du support (« Entrer dans une structure »). Hors de toute structure active.
 */
class PlatformController extends Controller
{
    /** Structures, avec leur activité (sans aucun montant). */
    public function structures(): JsonResponse
    {
        $count = fn (string $table) => DB::table($table)->selectRaw('structure_id, count(*) as n')->groupBy('structure_id')->pluck('n', 'structure_id');
        $last = fn (string $table) => DB::table($table)->selectRaw('structure_id, max(updated_at) as d')->groupBy('structure_id')->pluck('d', 'structure_id');
        [$markets, $orders, $expenses] = [$count('markets'), $count('orders'), $count('expenses')];
        $activity = collect(['markets', 'orders', 'expenses'])->map($last);
        $users = DB::table('structure_user')->selectRaw('structure_id, count(*) as n')->groupBy('structure_id')->pluck('n', 'structure_id');
        $open = SupportSession::open()->where('user_id', auth()->id())->pluck('structure_id');

        return response()->json(['data' => Structure::orderBy('name')->get()->map(fn (Structure $s) => [
            'id' => $s->id, 'name' => $s->name, 'acronym' => $s->acronym, 'legal_form' => $s->legal_form, 'rccm' => $s->rccm, 'ifu' => $s->ifu,
            'city' => $s->city, 'phone' => $s->phone, 'email' => $s->email, 'address' => $s->address,
            'brand_color' => $s->brand_color, 'accent_color' => $s->accent_color, 'logo_url' => $s->logoUrl(), 'active' => $s->active,
            'created_at' => $s->created_at?->toIso8601String(),
            'users' => (int) ($users[$s->id] ?? 0), 'markets' => (int) ($markets[$s->id] ?? 0), 'orders' => (int) ($orders[$s->id] ?? 0),
            'expenses' => (int) ($expenses[$s->id] ?? 0),
            'last_activity' => $activity->map(fn ($c) => $c[$s->id] ?? null)->filter()->max(),
            'admins' => $s->users()->wherePivot('role', Role::Admin->value)->orderBy('name')->get(['users.id', 'name', 'username'])
                ->map(fn ($u) => $u->only(['id', 'name', 'username']))->values(),
            'support_open' => $open->contains($s->id),
        ])->values()]);
    }

    /** Nouvelle structure et son premier administrateur (mot de passe provisoire, à changer à la connexion). */
    public function storeStructure(Request $request): JsonResponse
    {
        $data = $request->validate($this->structureRules() + [
            'admin.name' => ['required', 'string', 'max:120'],
            'admin.username' => ['required', 'string', 'min:3', 'max:50', 'regex:/^[A-Za-z0-9._-]+$/', $this->uniqueUsername()],
            'admin.email' => ['nullable', 'email', 'max:190', Rule::unique('users', 'email')],
            'admin.phone' => ['nullable', 'string', 'max:40'],
            'admin.password' => ['nullable', 'string', Password::min(6)],
        ], [], $this->attributes());

        $password = $data['admin']['password'] ?? $this->temporaryPassword();
        [$structure, $admin] = DB::transaction(function () use ($data, $password) {
            // Les listes de départ (banques, catégories, pièces, taux…) sont posées à la création (StructureDefaults).
            $structure = Structure::create(collect($data)->except('admin')->all() + ['active' => true]);
            $admin = User::create([
                'name' => $data['admin']['name'], 'username' => $data['admin']['username'], 'email' => $data['admin']['email'] ?? null,
                'phone' => $data['admin']['phone'] ?? null, 'password' => $password, 'must_change_password' => true, 'active' => true,
            ]);
            $structure->users()->attach($admin->id, ['role' => Role::Admin->value]);

            return [$structure, $admin];
        });

        return response()->json([
            'structure' => ['id' => $structure->id, 'name' => $structure->name],
            'admin' => ['id' => $admin->id, 'username' => $admin->username, 'name' => $admin->name],
            'temporary_password' => $password,
        ], 201);
    }

    public function updateStructure(Request $request, string $id): JsonResponse
    {
        $structure = Structure::findOrFail($id);
        $data = $request->validate(array_map(fn ($r) => ['sometimes', ...$r], $this->structureRules($structure->id)) + [
            'active' => ['sometimes', 'boolean'],
        ], [], $this->attributes());
        $structure->update($data);
        if (array_key_exists('active', $data) && ! $data['active']) {
            SupportSession::open()->where('structure_id', $structure->id)->update(['ended_at' => now()]);
        }

        return response()->json(['message' => $structure->active ? 'Structure enregistrée.' : 'Structure suspendue : ses utilisateurs ne peuvent plus y accéder.']);
    }

    /** Ajoute un administrateur à une structure (nouveau compte, ou compte existant par son pseudo). */
    public function addAdmin(Request $request, string $id): JsonResponse
    {
        $structure = Structure::findOrFail($id);
        $existing = $request->filled('username') ? User::findByLogin((string) $request->input('username')) : null;
        if ($existing) {
            $structure->users()->syncWithoutDetaching([$existing->id => ['role' => Role::Admin->value]]);
            $structure->users()->updateExistingPivot($existing->id, ['role' => Role::Admin->value]);

            return response()->json(['admin' => $existing->only(['id', 'name', 'username']), 'temporary_password' => null]);
        }
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'username' => ['required', 'string', 'min:3', 'max:50', 'regex:/^[A-Za-z0-9._-]+$/', $this->uniqueUsername()],
            'email' => ['nullable', 'email', 'max:190', Rule::unique('users', 'email')],
        ], [], ['name' => 'nom', 'username' => 'pseudo', 'email' => 'e-mail']);
        $password = $this->temporaryPassword();
        $admin = User::create($data + ['password' => $password, 'must_change_password' => true, 'active' => true]);
        $structure->users()->attach($admin->id, ['role' => Role::Admin->value]);

        return response()->json(['admin' => $admin->only(['id', 'name', 'username']), 'temporary_password' => $password], 201);
    }

    /** Comptes de toutes les structures. */
    public function users(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q'));
        $users = User::with('structures:id,name,acronym')
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('name', 'like', "%{$q}%")->orWhere('username', 'like', "%{$q}%")->orWhere('email', 'like', "%{$q}%")))
            ->orderByDesc('is_platform_admin')->orderBy('name')->limit(300)->get();

        return response()->json(['data' => $users->map(fn (User $u) => [
            'id' => $u->id, 'name' => $u->name, 'username' => $u->username, 'email' => $u->email, 'phone' => $u->phone,
            'active' => $u->active, 'is_platform_admin' => $u->is_platform_admin, 'must_change_password' => (bool) $u->must_change_password,
            'last_login_at' => $u->last_login_at?->toIso8601String(),
            'structures' => $u->structures->map(fn ($s) => ['id' => $s->id, 'name' => $s->acronym ?: $s->name, 'role' => $s->pivot->role])->values(),
        ])->values()]);
    }

    /** Mot de passe provisoire, affiché une seule fois ; à changer à la prochaine connexion. */
    public function resetPassword(string $id): JsonResponse
    {
        $user = User::findOrFail($id);
        abort_if($user->id === auth()->id(), 422, 'Changez votre propre mot de passe depuis « Mon compte ».');
        $password = $this->temporaryPassword();
        $user->update(['password' => $password, 'must_change_password' => true]);
        DB::table('sessions')->where('user_id', $user->id)->delete();

        return response()->json(['temporary_password' => $password]);
    }

    public function updateUser(Request $request, string $id): JsonResponse
    {
        $user = User::findOrFail($id);
        $data = $request->validate(['active' => ['required', 'boolean']]);
        abort_if($user->id === auth()->id() && ! $data['active'], 422, 'Vous ne pouvez pas désactiver votre propre compte.');
        $user->update($data);
        if (! $data['active']) {
            DB::table('sessions')->where('user_id', $user->id)->delete();
        }

        return response()->json(['message' => $data['active'] ? 'Compte réactivé.' : 'Compte désactivé : il ne peut plus se connecter.']);
    }

    /** « Entrer dans une structure » : accès du support, motif obligatoire, visible par la structure. */
    public function startSupport(Request $request, string $id): JsonResponse
    {
        $structure = Structure::findOrFail($id);
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']], [], ['reason' => 'motif']);
        $session = SupportSession::open()->where('user_id', auth()->id())->where('structure_id', $structure->id)->first()
            ?? SupportSession::create(['user_id' => auth()->id(), 'structure_id' => $structure->id, 'reason' => $data['reason'], 'started_at' => now()]);

        return response()->json(['id' => $session->id, 'structure_id' => $structure->id,
            'until' => $session->started_at->copy()->addHours(SupportSession::HOURS)->toIso8601String()]);
    }

    public function endSupport(string $id): JsonResponse
    {
        SupportSession::open()->where('user_id', auth()->id())->where('structure_id', (int) $id)->update(['ended_at' => now()]);

        return response()->json(['message' => 'Accès du support fermé.']);
    }

    /** Journal des accès du support (toutes structures). */
    public function supportLog(): JsonResponse
    {
        return response()->json(['data' => SupportSession::with(['user:id,name', 'structure:id,name,acronym'])->latest('started_at')->limit(200)->get()
            ->map(fn (SupportSession $s) => [
                'id' => $s->id, 'user' => $s->user->name, 'structure' => $s->structure->acronym ?: $s->structure->name, 'reason' => $s->reason,
                'started_at' => $s->started_at->toIso8601String(), 'ended_at' => $s->endedAt()?->toIso8601String(), 'open' => $s->isOpen(),
            ])->values()]);
    }

    private function structureRules(?int $ignore = null): array
    {
        return [
            'name' => ['required', 'string', 'max:190'],
            'acronym' => ['nullable', 'string', 'max:40'],
            'legal_form' => ['nullable', 'string', 'max:40'],
            'rccm' => ['nullable', 'string', 'max:60', Rule::unique('structures', 'rccm')->ignore($ignore)],
            'ifu' => ['nullable', 'string', 'max:40'],
            'city' => ['nullable', 'string', 'max:80'],
            'address' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:120'],
            'email' => ['nullable', 'email', 'max:190'],
            'brand_color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'accent_color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
        ];
    }

    private function attributes(): array
    {
        return [
            'name' => 'raison sociale', 'acronym' => 'sigle', 'legal_form' => 'forme juridique', 'city' => 'ville', 'address' => 'adresse',
            'phone' => 'téléphone', 'email' => 'e-mail', 'brand_color' => 'couleur principale', 'accent_color' => "couleur d'accent",
            'admin.name' => "nom de l'administrateur", 'admin.username' => "pseudo de l'administrateur",
            'admin.email' => "e-mail de l'administrateur", 'admin.password' => 'mot de passe',
        ];
    }

    private function uniqueUsername(): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) {
            if (User::where('username', mb_strtolower(trim((string) $value)))->exists()) {
                $fail('Ce pseudo est déjà utilisé. Choisissez-en un autre.');
            }
        };
    }

    /** Mot de passe provisoire lisible : « Kofa-4827-tuli ». */
    private function temporaryPassword(): string
    {
        $syll = fn () => collect(range(1, 2))->map(fn () => Str::of('bcdfgklmnprstvz')->substr(random_int(0, 14), 1).Str::of('aeiou')->substr(random_int(0, 4), 1))->implode('');

        return ucfirst($syll()).'-'.random_int(1000, 9999).'-'.$syll();
    }
}

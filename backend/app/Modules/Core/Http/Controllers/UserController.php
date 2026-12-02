<?php

namespace App\Modules\Core\Http\Controllers;

use App\Modules\Core\Models\User;
use App\Modules\Core\Support\CurrentStructure;
use App\Modules\Core\Support\Role;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Gestion des utilisateurs de la structure active, réservée à son administrateur.
 * Un compte peut appartenir à plusieurs structures : « retirer » un utilisateur
 * lui enlève l'accès à cette structure seulement.
 */
class UserController extends Controller
{
    public function __construct(private CurrentStructure $current) {}

    private const ATTRIBUTES = [
        'name' => 'nom complet',
        'username' => 'pseudo',
        'email' => 'adresse e-mail',
        'phone' => 'téléphone',
        'password' => 'mot de passe',
        'role' => 'rôle',
    ];

    public function index(Request $request): JsonResponse
    {
        $query = $this->current->get()->users()->orderBy('name');

        if ($q = trim((string) $request->query('q'))) {
            $query->where(fn ($w) => $w->where('name', 'like', "%$q%")->orWhere('username', 'like', "%$q%"));
        }

        return response()->json([
            'data' => $query->get()->map(fn (User $u) => $this->transform($u)),
            'meta' => ['can_write' => true],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'username' => ['required', 'string', 'min:3', 'max:50', 'regex:/^[A-Za-z0-9._-]+$/', $this->uniqueUsername()],
            'email' => ['nullable', 'email', 'max:255', Rule::unique('users', 'email')],
            'phone' => ['nullable', 'string', 'max:40'],
            'password' => ['required', 'string', Password::min(6)],
            'role' => ['required', Rule::enum(Role::class)],
        ], $this->messages(), self::ATTRIBUTES);

        $user = DB::transaction(function () use ($data) {
            $user = User::create([
                'name' => $data['name'],
                'username' => $data['username'],
                'email' => $data['email'] ?? null,
                'phone' => $data['phone'] ?? null,
                'password' => $data['password'],
            ]);
            $this->current->get()->users()->attach($user, ['role' => $data['role']]);

            return $user;
        });

        return response()->json($this->transform($this->member($user->id)), 201);
    }

    public function show(string $id): JsonResponse
    {
        return response()->json($this->transform($this->member($id)));
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $user = $this->member($id);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'username' => ['required', 'string', 'min:3', 'max:50', 'regex:/^[A-Za-z0-9._-]+$/', $this->uniqueUsername($user->id)],
            'email' => ['nullable', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'phone' => ['nullable', 'string', 'max:40'],
            'role' => ['required', Rule::enum(Role::class)],
            'password' => ['nullable', 'string', Password::min(6)],
        ], $this->messages(), self::ATTRIBUTES);

        if ($user->id === $request->user()->id && $data['role'] !== Role::Admin->value) {
            abort(422, 'Vous ne pouvez pas retirer votre propre rôle d’administrateur.');
        }

        DB::transaction(function () use ($user, $data) {
            $user->fill(collect($data)->only(['name', 'username', 'email', 'phone'])->all());
            if (! empty($data['password'])) {
                $user->password = $data['password'];
            }
            $user->save();
            $this->current->get()->users()->updateExistingPivot($user->id, ['role' => $data['role']]);
        });

        return response()->json($this->transform($this->member($user->id)));
    }

    /** Retire l'accès à la structure active (le compte reste valable ailleurs). */
    public function destroy(Request $request, string $id): JsonResponse
    {
        $user = $this->member($id);
        abort_if($user->id === $request->user()->id, 422, 'Vous ne pouvez pas retirer votre propre accès.');

        $this->current->get()->users()->detach($user->id);

        return response()->json(['message' => 'Accès retiré.']);
    }

    private function member(string|int $id): User
    {
        return $this->current->get()->users()->where('users.id', $id)->firstOrFail();
    }

    private function uniqueUsername(?int $ignore = null)
    {
        // Comparaison en minuscules : « Mariam » et « mariam » sont le même pseudo.
        return function (string $attribute, mixed $value, \Closure $fail) use ($ignore) {
            $exists = User::where('username', mb_strtolower(trim($value)))
                ->when($ignore, fn ($q) => $q->where('id', '!=', $ignore))
                ->exists();
            if ($exists) {
                $fail('Ce pseudo est déjà utilisé. Choisissez-en un autre.');
            }
        };
    }

    private function messages(): array
    {
        return [
            'username.regex' => 'Le pseudo ne peut contenir que des lettres sans accent, des chiffres, des points, tirets ou soulignés, sans espace.',
            'email.unique' => 'Cette adresse e-mail est déjà utilisée par un autre compte.',
        ];
    }

    private function transform(User $u): array
    {
        return [
            'id' => $u->id,
            'name' => $u->name,
            'username' => $u->username,
            'email' => $u->email,
            'phone' => $u->phone,
            'role' => $u->pivot->role,
            'active' => $u->active,
            'is_me' => $u->id === auth()->id(),
        ];
    }
}

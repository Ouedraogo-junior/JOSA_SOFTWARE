<?php

namespace App\Modules\Core\Database\Factories;

use App\Modules\Core\Models\Structure;
use App\Modules\Core\Models\User;
use App\Modules\Core\Support\Role;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/** @extends Factory<User> */
class UserFactory extends Factory
{
    protected $model = User::class;

    protected static ?string $password;

    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'username' => fake()->unique()->userName(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            'is_platform_admin' => false,
            'active' => true,
        ];
    }

    /** Rattache l'utilisateur à une structure avec un rôle. */
    public function in(Structure $structure, Role $role = Role::Agent): static
    {
        return $this->afterCreating(
            fn (User $user) => $user->structures()->attach($structure, ['role' => $role->value])
        );
    }
}

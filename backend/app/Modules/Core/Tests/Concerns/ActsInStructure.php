<?php

namespace App\Modules\Core\Tests\Concerns;

use App\Modules\Core\Models\Structure;
use App\Modules\Core\Models\User;
use App\Modules\Core\Support\CurrentStructure;
use App\Modules\Core\Support\Role;

/** Outils de test partagés par les modules : agir dans une structure avec un rôle. */
trait ActsInStructure
{
    protected function memberOf(Structure $structure, Role $role = Role::Admin): User
    {
        return User::factory()->in($structure, $role)->create();
    }

    /** Requêtes suivantes : connecté en tant que $user, dans la structure $structure. */
    protected function actingIn(Structure $structure, Role|User $who = Role::Admin): static
    {
        $user = $who instanceof User ? $who : $this->memberOf($structure, $who);
        app(CurrentStructure::class)->clear();
        $this->flushHeaders();

        return $this->actingAs($user)->withHeaders([
            'X-Structure-Id' => (string) $structure->id,
            'Accept' => 'application/json',
        ]);
    }

    /** Exécute $callback avec $structure comme structure active (création de données de test). */
    protected function within(Structure $structure, callable $callback): mixed
    {
        $current = app(CurrentStructure::class);
        $current->set($structure, Role::Admin);

        try {
            return $callback();
        } finally {
            $current->clear();
        }
    }
}

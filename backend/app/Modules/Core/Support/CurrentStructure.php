<?php

namespace App\Modules\Core\Support;

use App\Modules\Core\Models\Structure;

/**
 * Structure active pour la requête en cours, et rôle de l'utilisateur dans celle-ci.
 * Enregistrée comme singleton ; remplie par le middleware SetCurrentStructure.
 */
class CurrentStructure
{
    private ?Structure $structure = null;

    private ?Role $role = null;

    public function set(Structure $structure, Role $role): void
    {
        $this->structure = $structure;
        $this->role = $role;
    }

    public function clear(): void
    {
        $this->structure = null;
        $this->role = null;
    }

    public function has(): bool
    {
        return $this->structure !== null;
    }

    public function get(): ?Structure
    {
        return $this->structure;
    }

    public function id(): ?int
    {
        return $this->structure?->id;
    }

    public function role(): ?Role
    {
        return $this->role;
    }

    public function isAdmin(): bool
    {
        return $this->role === Role::Admin;
    }
}

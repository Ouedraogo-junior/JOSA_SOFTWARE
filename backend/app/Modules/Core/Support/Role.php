<?php

namespace App\Modules\Core\Support;

/** Rôle d'un utilisateur dans une structure. */
enum Role: string
{
    case Admin = 'admin';
    case Agent = 'agent';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Administrateur',
            self::Agent => 'Agent',
        };
    }
}

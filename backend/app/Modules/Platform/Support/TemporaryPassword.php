<?php

namespace App\Modules\Platform\Support;

use Illuminate\Support\Str;

/** Mot de passe provisoire facile à dicter (« Bati-4821-moru »), à changer à la première connexion. */
class TemporaryPassword
{
    public static function make(): string
    {
        $syll = fn () => collect(range(1, 2))->map(fn () => Str::of('bcdfgklmnprstvz')->substr(random_int(0, 14), 1).Str::of('aeiou')->substr(random_int(0, 4), 1))->implode('');

        return ucfirst($syll()).'-'.random_int(1000, 9999).'-'.$syll();
    }
}

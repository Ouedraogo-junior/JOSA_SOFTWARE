<?php

namespace App\Modules\Core\Http\Requests;

use App\Modules\Core\Models\User;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Connexion avec un identifiant unique : pseudo ou adresse e-mail.
 * Un identifiant contenant « @ » est traité comme un e-mail, sinon comme un pseudo.
 */
class LoginRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'login' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string'],
            'remember' => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'login.required' => 'Saisissez votre pseudo ou votre adresse e-mail.',
            'password.required' => 'Le mot de passe est obligatoire.',
        ];
    }

    /** Vérifie les identifiants, avec 5 tentatives par minute au maximum. */
    public function authenticate(): void
    {
        $login = Str::lower(trim($this->string('login')));
        $key = Str::transliterate($login.'|'.$this->ip());

        if (RateLimiter::tooManyAttempts($key, 5)) {
            event(new Lockout($this));
            $seconds = RateLimiter::availableIn($key);

            throw ValidationException::withMessages([
                'login' => "Trop de tentatives. Réessayez dans {$seconds} secondes.",
            ]);
        }

        $user = User::findByLogin($login);

        // Même message d'erreur que le compte existe ou non, pour ne rien révéler.
        if (! $user || ! $user->active || ! Hash::check($this->string('password'), $user->password)) {
            RateLimiter::hit($key);

            throw ValidationException::withMessages([
                'login' => 'Identifiant ou mot de passe incorrect.',
            ]);
        }

        Auth::guard('web')->login($user, $this->boolean('remember'));
        RateLimiter::clear($key);
    }
}

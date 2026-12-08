<?php

namespace App\Modules\Core\Models;

use App\Modules\Core\Database\Factories\UserFactory;
use App\Modules\Core\Support\Role;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected $fillable = ['name', 'username', 'email', 'phone', 'password', 'is_platform_admin', 'active', 'must_change_password', 'last_login_at'];

    protected $hidden = ['password', 'remember_token'];

    /**
     * Le pseudo est toujours enregistré en minuscules et sans espaces autour,
     * pour que « Mariam » et « mariam » désignent le même compte.
     */
    protected function username(): Attribute
    {
        return Attribute::make(
            set: fn (?string $value) => $value === null ? null : Str::lower(trim($value)),
        );
    }

    /** E-mail en minuscules ; une chaîne vide devient « pas d'e-mail ». */
    protected function email(): Attribute
    {
        return Attribute::make(
            set: fn (?string $value) => ($value === null || trim($value) === '') ? null : Str::lower(trim($value)),
        );
    }

    /** Trouve un compte à partir d'un pseudo ou d'une adresse e-mail. */
    public static function findByLogin(string $login): ?self
    {
        $login = Str::lower(trim($login));
        $column = str_contains($login, '@') ? 'email' : 'username';

        return static::where($column, $login)->first();
    }

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_platform_admin' => 'boolean',
            'active' => 'boolean',
            'must_change_password' => 'boolean',
            'last_login_at' => 'datetime',
        ];
    }

    public function structures(): BelongsToMany
    {
        return $this->belongsToMany(Structure::class)->withPivot('role')->withTimestamps();
    }

    /** Rôle dans une structure, ou null si l'utilisateur n'y est pas rattaché. */
    public function roleIn(Structure|int $structure): ?Role
    {
        $id = $structure instanceof Structure ? $structure->id : $structure;
        $pivot = $this->structures()->where('structures.id', $id)->where('structures.active', true)->first()?->pivot;

        return $pivot ? Role::from($pivot->role) : null;
    }

    protected static function newFactory(): UserFactory
    {
        return UserFactory::new();
    }
}

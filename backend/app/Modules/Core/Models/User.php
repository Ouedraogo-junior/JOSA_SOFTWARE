<?php

namespace App\Modules\Core\Models;

use App\Modules\Core\Database\Factories\UserFactory;
use App\Modules\Core\Support\Role;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected $fillable = ['name', 'email', 'phone', 'password', 'is_platform_admin', 'active'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_platform_admin' => 'boolean',
            'active' => 'boolean',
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

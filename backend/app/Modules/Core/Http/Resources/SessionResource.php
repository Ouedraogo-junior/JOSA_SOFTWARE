<?php

namespace App\Modules\Core\Http\Resources;

use App\Modules\Core\Models\SupportSession;
use App\Modules\Core\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Utilisateur connecté et structures auxquelles il a accès. */
class SessionResource extends JsonResource
{
    public static $wrap = null;

    public function toArray(Request $request): array
    {
        /** @var User $user */
        $user = $this->resource;

        return [
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'username' => $user->username,
                'email' => $user->email,
                'is_platform_admin' => $user->is_platform_admin,
                'must_change_password' => (bool) $user->must_change_password,
            ],
            'structures' => $user->structures()
                ->where('structures.active', true)
                ->orderBy('name')
                ->get()
                ->map(fn ($s) => [
                    'id' => $s->id,
                    'name' => $s->name,
                    'acronym' => $s->acronym,
                    'role' => $s->pivot->role,
                    'brand_color' => $s->brand_color,
                    'accent_color' => $s->accent_color,
                    'logo_url' => $s->logoUrl(),
                    'support' => false,
                ])
                // Superadmin : structures où un accès du support est ouvert.
                ->concat($user->is_platform_admin ? SupportSession::open()->where('user_id', $user->id)->with('structure')->get()
                    ->map(fn (SupportSession $x) => [
                        'id' => $x->structure->id,
                        'name' => $x->structure->name,
                        'acronym' => $x->structure->acronym,
                        'role' => 'admin',
                        'brand_color' => $x->structure->brand_color,
                        'accent_color' => $x->structure->accent_color,
                        'logo_url' => $x->structure->logoUrl(),
                        'support' => true,
                        'support_until' => $x->started_at->copy()->addHours(SupportSession::HOURS)->toIso8601String(),
                    ]) : [])
                ->unique('id')
                ->values(),
        ];
    }
}

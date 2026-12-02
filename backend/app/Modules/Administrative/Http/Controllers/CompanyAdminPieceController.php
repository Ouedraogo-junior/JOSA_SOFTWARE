<?php

namespace App\Modules\Administrative\Http\Controllers;

use App\Modules\Administrative\Models\CompanyAdminPiece;
use App\Modules\Core\Http\Controllers\ResourceController;
use App\Modules\Settings\Models\AdminPieceType;
use App\Modules\Settings\Services\SettingsService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * Pièces administratives obtenues par la structure.
 * La date d'expiration est calculée à partir de la durée de validité du type de pièce
 * si elle n'est pas saisie.
 */
class CompanyAdminPieceController extends ResourceController
{
    protected string $model = CompanyAdminPiece::class;

    protected bool $adminOnlyWrite = true;

    protected array $searchable = ['reference', 'notes'];

    protected string $orderBy = 'issued_at';

    protected string $orderDirection = 'desc';

    protected array $with = ['type', 'file'];

    protected function query(Request $request): Builder
    {
        return parent::query($request)
            ->when($request->query('type'), fn ($q, $type) => $q->where('admin_piece_type_id', $type));
    }

    protected function rules(Request $request, ?Model $item): array
    {
        $sid = $this->current->id();

        return [
            'admin_piece_type_id' => ['required', Rule::exists('admin_piece_types', 'id')->where('structure_id', $sid)],
            'reference' => ['nullable', 'string', 'max:120'],
            'issued_at' => ['required', 'date', 'before_or_equal:today'],
            'expires_at' => ['nullable', 'date', 'after_or_equal:issued_at'],
            'file_id' => ['nullable', Rule::exists('files', 'id')->where('structure_id', $sid)],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    protected function attributes(): array
    {
        return [
            'admin_piece_type_id' => 'pièce', 'reference' => 'référence', 'issued_at' => "date d'obtention",
            'expires_at' => "date d'expiration", 'file_id' => 'fichier', 'notes' => 'remarques',
        ];
    }

    protected function messages(): array
    {
        return ['issued_at.before_or_equal' => "La date d'obtention ne peut pas être dans le futur."];
    }

    protected function prepare(array $data, Request $request, ?Model $item): array
    {
        if (empty($data['expires_at'])) {
            $validity = AdminPieceType::find($data['admin_piece_type_id'])?->validity_days;
            $data['expires_at'] = $validity ? Carbon::parse($data['issued_at'])->addDays($validity)->toDateString() : null;
        }

        return $data;
    }

    protected function transform(Model $item): array
    {
        return $item->toArray() + $item->status($this->warnDays());
    }

    /**
     * Situation de chaque pièce exigée : la plus récente obtenue, ou « manquante ».
     * Servira aussi au suivi des pièces après soumission (étape 5).
     */
    public function overview(): JsonResponse
    {
        $warn = $this->warnDays();
        $types = AdminPieceType::where('active', true)->orderBy('position')->get();
        $latest = CompanyAdminPiece::with('file')
            ->whereIn('admin_piece_type_id', $types->pluck('id'))
            ->orderByDesc('issued_at')->orderByDesc('id')
            ->get()
            ->unique('admin_piece_type_id')
            ->keyBy('admin_piece_type_id');

        return response()->json($types->map(function (AdminPieceType $type) use ($latest, $warn) {
            $piece = $latest->get($type->id);

            return [
                'type' => $type->only(['id', 'code', 'name', 'validity_days', 'default_cost']),
                'piece' => $piece?->toArray(),
                ...($piece ? $piece->status($warn) : ['status' => 'manquante', 'days_left' => null]),
            ];
        })->values());
    }

    private function warnDays(): int
    {
        return (int) app(SettingsService::class)->get('alerts.piece_expiry_days');
    }
}

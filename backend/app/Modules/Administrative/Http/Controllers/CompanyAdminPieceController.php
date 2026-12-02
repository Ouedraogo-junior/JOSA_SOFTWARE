<?php

namespace App\Modules\Administrative\Http\Controllers;

use App\Modules\Administrative\Models\CompanyAdminPiece;
use App\Modules\Administrative\Services\AdminPieceOverview;
use App\Modules\Core\Http\Controllers\ResourceController;
use App\Modules\Expenses\Services\ExpenseRecorder;
use App\Modules\Settings\Models\AdminPieceType;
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

    protected array $with = ['type', 'file', 'expense:id,source_type,source_id,amount,status'];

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
            // Coût payé pour obtenir la pièce : crée une demande de dépense « Pièces administratives ».
            'cost' => ['nullable', 'integer', 'min:0', 'max:99999999'],
        ];
    }

    protected function attributes(): array
    {
        return [
            'admin_piece_type_id' => 'pièce', 'reference' => 'référence', 'issued_at' => "date d'obtention",
            'expires_at' => "date d'expiration", 'file_id' => 'fichier', 'notes' => 'remarques', 'cost' => 'coût',
        ];
    }

    protected function messages(): array
    {
        return ['issued_at.before_or_equal' => "La date d'obtention ne peut pas être dans le futur."];
    }

    protected function prepare(array $data, Request $request, ?Model $item): array
    {
        unset($data['cost']);
        if (empty($data['expires_at'])) {
            $validity = AdminPieceType::find($data['admin_piece_type_id'])?->validity_days;
            $data['expires_at'] = $validity ? Carbon::parse($data['issued_at'])->addDays($validity)->toDateString() : null;
        }

        return $data;
    }

    protected function saved(Model $item, array $data, Request $request): void
    {
        /** @var CompanyAdminPiece $item */
        if (! array_key_exists('cost', $data)) {
            return;
        }
        $type = $item->type()->first();
        app(ExpenseRecorder::class)->syncFor($item, 'pieces', [
            'label' => "Obtention de la pièce {$type->code} — {$type->name}",
            'amount' => (int) ($data['cost'] ?? 0),
            'spent_on' => $item->issued_at->toDateString(),
            'file_id' => $item->file_id,
        ]);
    }

    protected function transform(Model $item): array
    {
        return $item->toArray() + $item->status($this->warnDays());
    }

    /** Situation de chaque pièce exigée (voir AdminPieceOverview). */
    public function overview(AdminPieceOverview $overview): JsonResponse
    {
        return response()->json($overview->rows());
    }

    private function warnDays(): int
    {
        return app(AdminPieceOverview::class)->warnDays();
    }
}

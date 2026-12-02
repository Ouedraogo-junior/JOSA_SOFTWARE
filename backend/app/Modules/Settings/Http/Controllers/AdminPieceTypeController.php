<?php

namespace App\Modules\Settings\Http\Controllers;

use App\Modules\Core\Http\Controllers\ResourceController;
use App\Modules\Settings\Models\AdminPieceType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/** Types de pièces administratives exigées au dépôt (liste propre à chaque structure). */
class AdminPieceTypeController extends ResourceController
{
    protected string $model = AdminPieceType::class;

    protected bool $adminOnlyWrite = true;

    protected array $searchable = ['code', 'name'];

    protected string $orderBy = 'position';

    protected function rules(Request $request, ?Model $item): array
    {
        return [
            'code' => ['required', 'string', 'max:20', $this->uniqueInStructure('admin_piece_types', 'code', $item)],
            'name' => ['required', 'string', 'max:200'],
            'validity_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
            'default_cost' => ['nullable', 'integer', 'min:0'],
            'position' => ['nullable', 'integer', 'min:0', 'max:999'],
            'active' => ['sometimes', 'boolean'],
        ];
    }

    protected function attributes(): array
    {
        return ['validity_days' => 'durée de validité', 'default_cost' => 'coût habituel', 'position' => 'ordre'];
    }

    protected function prepare(array $data, Request $request, ?Model $item): array
    {
        $data['code'] = mb_strtoupper(trim($data['code']));
        $data['default_cost'] = $data['default_cost'] ?? 0;
        $data['position'] = $data['position'] ?? ((int) AdminPieceType::max('position') + 1);

        return $data;
    }
}

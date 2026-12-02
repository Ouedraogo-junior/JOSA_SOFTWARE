<?php

namespace App\Modules\Administrative\Http\Controllers;

use App\Modules\Administrative\Models\Litigation;
use App\Modules\Core\Http\Controllers\ResourceController;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class LitigationController extends ResourceController
{
    protected string $model = Litigation::class;

    protected bool $adminOnlyWrite = true;

    protected array $searchable = ['opponent', 'cause'];

    protected string $orderBy = 'created_at';

    protected string $orderDirection = 'desc';

    protected function rules(Request $request, ?Model $item): array
    {
        return [
            'opponent' => ['required', 'string', 'max:255'],
            'cause' => ['nullable', 'string', 'max:2000'],
            'amount' => ['nullable', 'integer', 'min:0'],
            'started_on' => ['nullable', 'date'],
            'closed' => ['sometimes', 'boolean'],
        ];
    }

    protected function attributes(): array
    {
        return ['opponent' => 'partie adverse', 'cause' => 'cause du litige', 'started_on' => 'date de début'];
    }
}

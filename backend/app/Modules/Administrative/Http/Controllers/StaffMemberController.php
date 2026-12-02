<?php

namespace App\Modules\Administrative\Http\Controllers;

use App\Modules\Administrative\Models\StaffMember;
use App\Modules\Core\Http\Controllers\ResourceController;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class StaffMemberController extends ResourceController
{
    protected string $model = StaffMember::class;

    protected bool $adminOnlyWrite = true;

    protected array $searchable = ['full_name', 'position', 'qualification'];

    protected string $orderBy = 'full_name';

    protected array $with = ['cv'];

    protected function rules(Request $request, ?Model $item): array
    {
        return [
            'full_name' => ['required', 'string', 'max:255'],
            'birth_date' => ['nullable', 'date', 'before:today'],
            'birth_place' => ['nullable', 'string', 'max:120'],
            'position' => ['nullable', 'string', 'max:150'],
            'qualification' => ['nullable', 'string', 'max:255'],
            'years_experience' => ['nullable', 'integer', 'min:0', 'max:70'],
            'hired_at' => ['nullable', 'date'],
            'career' => ['nullable', 'string', 'max:10000'],
            'cv_file_id' => ['nullable', Rule::exists('files', 'id')->where('structure_id', $this->current->id())],
            'active' => ['sometimes', 'boolean'],
        ];
    }

    protected function attributes(): array
    {
        return [
            'full_name' => 'nom et prénoms', 'birth_date' => 'date de naissance', 'birth_place' => 'lieu de naissance',
            'position' => 'poste', 'qualification' => 'qualification', 'years_experience' => "années d'expérience",
            'hired_at' => "date d'embauche", 'career' => 'parcours professionnel', 'cv_file_id' => 'CV',
        ];
    }
}

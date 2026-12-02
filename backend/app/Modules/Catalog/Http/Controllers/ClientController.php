<?php

namespace App\Modules\Catalog\Http\Controllers;

use App\Modules\Catalog\Models\Client;
use App\Modules\Core\Http\Controllers\ResourceController;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Clients des marchés privés : IFU et RCCM obligatoires pour une entreprise. */
class ClientController extends ResourceController
{
    protected string $model = Client::class;

    protected array $searchable = ['name', 'contact_name', 'phone', 'ifu', 'rccm'];

    protected function rules(Request $request, ?Model $item): array
    {
        return [
            'type' => ['required', Rule::in(['entreprise', 'particulier'])],
            'name' => ['required', 'string', 'max:255'],
            'contact_name' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:80'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'ifu' => ['required_if:type,entreprise', 'nullable', 'string', 'max:40'],
            'rccm' => ['required_if:type,entreprise', 'nullable', 'string', 'max:60'],
            'active' => ['sometimes', 'boolean'],
        ];
    }

    protected function attributes(): array
    {
        return ['type' => 'type de client', 'name' => 'nom ou raison sociale', 'contact_name' => 'personne à contacter'];
    }

    protected function messages(): array
    {
        return [
            'ifu.required_if' => "L'IFU est obligatoire pour une entreprise.",
            'rccm.required_if' => 'Le RCCM est obligatoire pour une entreprise.',
        ];
    }

    protected function prepare(array $data, Request $request, ?Model $item): array
    {
        foreach (['ifu', 'rccm'] as $key) {
            if (isset($data[$key])) {
                $data[$key] = mb_strtoupper(trim($data[$key]));
            }
        }

        return $data;
    }
}

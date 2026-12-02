<?php

namespace App\Modules\Settings\Http\Controllers;

use App\Modules\Settings\Models\ProcedureType;

class ProcedureTypeController extends SimpleListController
{
    protected string $model = ProcedureType::class;

    protected string $table = 'procedure_types';
}

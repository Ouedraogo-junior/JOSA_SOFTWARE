<?php

namespace App\Modules\Settings\Http\Controllers;

use App\Modules\Settings\Models\Unit;

class UnitController extends SimpleListController
{
    protected string $model = Unit::class;

    protected string $table = 'units';
}

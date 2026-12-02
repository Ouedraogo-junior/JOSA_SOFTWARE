<?php

namespace App\Modules\Settings\Http\Controllers;

use App\Modules\Settings\Models\Salutation;

class SalutationController extends SimpleListController
{
    protected string $model = Salutation::class;

    protected string $table = 'salutations';
}

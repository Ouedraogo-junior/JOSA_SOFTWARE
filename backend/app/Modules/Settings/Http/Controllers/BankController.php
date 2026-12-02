<?php

namespace App\Modules\Settings\Http\Controllers;

use App\Modules\Settings\Models\Bank;

class BankController extends SimpleListController
{
    protected string $model = Bank::class;

    protected string $table = 'banks';
}

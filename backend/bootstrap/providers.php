<?php

use App\Modules\Core\CoreServiceProvider;
use App\Providers\AppServiceProvider;

return [
    AppServiceProvider::class,

    // Modules métier : un fournisseur par module, ajoutés au fil des parties.
    CoreServiceProvider::class,
];

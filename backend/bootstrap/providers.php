<?php

use App\Modules\Administrative\AdministrativeServiceProvider;
use App\Modules\Catalog\CatalogServiceProvider;
use App\Modules\Core\CoreServiceProvider;
use App\Modules\Documents\DocumentsServiceProvider;
use App\Modules\Expenses\ExpensesServiceProvider;
use App\Modules\Markets\MarketsServiceProvider;
use App\Modules\Orders\OrdersServiceProvider;
use App\Modules\Platform\PlatformServiceProvider;
use App\Modules\Settings\SettingsServiceProvider;
use App\Providers\AppServiceProvider;

return [
    AppServiceProvider::class,

    // Modules métier : un fournisseur par module, ajoutés au fil des parties.
    CoreServiceProvider::class,
    SettingsServiceProvider::class,
    CatalogServiceProvider::class,
    ExpensesServiceProvider::class,
    AdministrativeServiceProvider::class,
    MarketsServiceProvider::class,
    OrdersServiceProvider::class,
    PlatformServiceProvider::class,
    DocumentsServiceProvider::class,
];

<?php

use Illuminate\Support\Facades\Route;
use Modules\PaymentGateways\Http\Controllers\Panel\CountrySellsToAgencyController;

/*
| Country -> charge agency sale. Mounted under the existing /country (country account) portal so it inherits that gate's auth stack:
| the seller is a country account, the handler lives in the feature that owns the agency end.
*/
Route::group(
    [
        'prefix' => 'country',
        'middleware' => [
            'web',
            'admin.auth',
            'admin.pjax',
            'admin.log',
            'admin.bootstrap',
            'multiLanguage',
            // Every other /country group carries portal.type; this one declares its own stack, so the gate is named here. The
            // CountryAccount global scope (type = 'country') and the controller's ofType('country') lookup are the second line,
            // not the first: a money endpoint does not rest on a model scope for its portal boundary.
            'portal.type:country,sub_country',
            'admin.rbac',
        ],
        'as' => 'country.shipping.',
    ],
    function () {
        Route::post('shipping-agency/sell', [CountrySellsToAgencyController::class, 'sell'])->name('sell');
    }
);

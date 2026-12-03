<?php

use Illuminate\Support\Facades\Route;

// The old uri of the region charge reports (until 2026-10-23 in the base app/Admin/routes.php): same uri and middleware.
Route::group([
    'prefix' => config('admin.route.prefix'),
    'middleware' => ['web', 'admin', 'admin.access', 'adminIp', 'multiLanguage', 'admin.rbac'],
    'as' => config('admin.route.prefix') . '.',
], function () {
    // the two switches of a charging agent's selling, saved from the charge settings page (declared with the page: the settings permission)
    Route::post('/charges-settings/agent-switches', [\Modules\PaymentGateways\Admin\Controllers\ChargesSettingController::class, 'saveAgentSwitches'])->name('charges-settings.agent-switches');
    Route::get('/area-manager-charges-reports', fn () => redirect(admin_url('region-charges-reports'), 301));
});

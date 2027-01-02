<?php

use Illuminate\Support\Facades\Route;

// The user profile's "show invite code" switch (until 2026-10-23 in the base app/Admin/routes.php): same uri, name and middleware.
Route::group([
    'prefix' => 'admin',
    'middleware' => ['web', 'admin', 'admin.rbac'],
], function () {
    Route::post('users/{id}/toggle-invite-code', \Modules\Invitation\Admin\Controllers\InviteCodeSwitchController::class)->name('users.toggle-invite-code');
});

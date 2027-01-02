<?php

use Illuminate\Support\Facades\Route;
use Modules\Family\Http\Controllers\web\UserFamilyKickController;

// "Kick this user out of his family" on the user profile: the same group, middleware, uri and name it had in app/Admin/routes.php.
Route::group([
    'prefix' => 'admin',
    'middleware' => ['web', 'admin', 'admin.rbac'],
], function () {
    Route::post('users/{id}/kick-family', [UserFamilyKickController::class, 'kickFamily'])->name('users.kick-family');
});

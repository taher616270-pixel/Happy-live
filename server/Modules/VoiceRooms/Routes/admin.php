<?php

use Illuminate\Support\Facades\Route;
use Modules\VoiceRooms\Admin\Controllers\RoomController;
use Modules\VoiceRooms\Entities\Room;
use Modules\VoiceRooms\Entities\RoomVisitor;

/*
 * The voice rooms' panel routes that are not registry screens (closures, legacy aliases): until 2026-10-23 they sat in the base route
 * files (app/Admin/routes.php, routes/web.php). Same uris, names, verbs and middleware as there.
 */

// the platform admin's group (app/Admin/routes.php)
Route::group([
    'prefix' => config('admin.route.prefix'),
    'middleware' => ['web', 'admin', 'admin.access', 'adminIp', 'multiLanguage', 'admin.rbac'],
    'as' => config('admin.route.prefix') . '.',
], function () {
    Route::get('api/room-subcategories', function (\Illuminate\Http\Request $request) {
        $parentId = $request->get('q');
        $categories = \Modules\VoiceRooms\Entities\RoomCategory::where('enable', 1)
            ->where('parent_id', $parentId)
            ->get(['id', 'name as text']);
        return $categories;
    });
    Route::get('room-vips/{path?}', function (?string $path = null) {
        return redirect(admin_url('room-levels' . ($path ? '/' . $path : '')), 301);
    })->where('path', '.*');
    Route::post('rooms/{room}/pin', [RoomController::class, 'togglePin'])->name('rooms.pin');
});

// the web stack of routes/web.php
Route::middleware(['web', 'throttle:40,1'])->group(function () {
    Route::middleware(['admin'])->post('/update-rooms', function () {
        RoomVisitor::whereDate('created_at', '<', date("Y-m-d"))->delete();
        return "done";
    });

    Route::middleware(['admin'])->post('/update-rooms-microphone', function () {
        Room::withoutVisitorsAndActiveMic()->update([
            'microphone' => '0,0,0,0,0,0,0,0,0,0'
        ]);
        return "done";
    });
});

// The URLs of this feature's dashboard cards (until 2026-10-27 rows of the base config/portal_screens.php): same uris, names and middleware.
\App\Admin\Support\DashboardCardRoutes::register([
    ['statistics/top-users-data', 'topUsersData'],
    ['statistics/distribution-rooms', 'distributionRooms'],
    ['statistics/top-room-gifts', 'topRoomGifts'],
    ['statistics/active-rooms', 'averageActiveRooms'],
    ['statistics/room-stats', 'roomStats'],
    ['statistics/peak-hours', 'peakHours', 'statistics.owner.peak-hours'],
    ['statistics/rooms-activity', 'roomsActivity', 'statistics.owner.rooms-activity'],
    ['statistics/top-users-visits', 'topUsersVisits', 'statistics.top-users-visits'],
]);

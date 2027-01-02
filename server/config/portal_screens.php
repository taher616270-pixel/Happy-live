<?php

use App\Admin\Controllers\MediaTypeDetectController as AdminMediaTypeDetectController;
use App\Admin\Controllers\MultiLanguageController as AdminMultiLanguageController;
use App\Admin\Controllers\AdminUserController as AdminAdminUserController;
use App\Admin\Controllers\RoleControllerNew as AdminRoleControllerNew;
use App\Admin\Controllers\PermissionController as AdminPermissionController;
use App\Admin\Controllers\AppFeatureController as AdminAppFeatureController;
use App\Http\Controllers\QueueMonitorController as AdminQueueMonitorController;
use App\Admin\Controllers\UserController as AdminUserController;
use App\Admin\Controllers\UserStatisticsController as AdminUserStatisticsController;
use App\Admin\Controllers\DeleteAccountController as AdminDeleteAccountController;
use App\Admin\Controllers\AllStatisticController as AdminAllStatisticController;
use App\Admin\Controllers\PageController as AdminPageController;
use App\Admin\Controllers\MenuController as AdminMenuController;
use App\Admin\Controllers\TrashedUserAccountController as AdminTrashedUserAccountController;
use App\Admin\Controllers\AppDefaultScreenSettingsController as AdminAppDefaultScreenSettingsController;
use App\Admin\Controllers\BanController as AdminBanController;
use App\Admin\Controllers\LanguageController as AdminLanguageController;
use App\Admin\Controllers\TranslationController as AdminTranslationController;
use App\Admin\Controllers\SettingController as AdminSettingController;
use App\Admin\Controllers\NotificationsTemplatesController as AdminNotificationsTemplatesController;
use App\Admin\Controllers\MyNotificationSettingsController as AdminMyNotificationSettingsController;
use App\Admin\Controllers\NotificationSettingsController as AdminNotificationSettingsController;
use App\Admin\Controllers\MailSettingsController as AdminMailSettingsController;
use App\Admin\Controllers\PusherSettingsController as AdminPusherSettingsController;
use App\Http\Controllers\Dashboard\Notification\AdminNotificationController as AdminAppHttpControllersDashboardNotificationAdminNotificationController;
use App\Admin\Controllers\NotificationController as AdminNotificationController;

/**
 * The panel screens each portal serves, as data.
 *
 * ONE place answers "which routes does the <portal> panel have for this screen": App\Support\Routing\PortalScreens
 * reads it and Route::portalScreens('<portal>'), called inside the portal's own route group, registers them. The
 * group still owns the prefix, the name prefix and the middleware; this file owns the screens, the verbs and the
 * actions. tests/Feature/Routes/PortalRouteTablesGoldenTest proves a move into this file changes no route.
 *
 *   screens.<key>.controller      the class that serves the screen (one per screen is the goal of the epic; today
 *                                 it is still each portal's own class, named per screen row)
 *   screens.<key>.portals.<p>     the ordered route entries of portal <p>:
 *                                   ['resource', uri, ['only'|'except' => [...], 'reason' => '...', 'names' => [...], 'middleware' => [...]]]
 *                                   [verb, uri, controller method, route name|null, controller class (optional)]
 *
 * A resource entry that narrows its verbs (only / except) must carry a `reason`: a route that exists when it should
 * not is a route-exposure bug, and the reason is what a
 * reviewer reads. PortalScreens refuses an entry without one, and tests/Feature/Routes/PortalScreensRegistryTest checks
 * the whole file.
 *
 * A portal's screens are declared here once its route file moves to this registry; anything still written by hand in a route file
 * moves one portal (one branch) at a time.
 */

return [
    'screens' => [

        // ---- the PLATFORM ADMIN panel (the main 'admin.' group of app/Admin/routes.php) ---------------------------------

        'admin-media-type-detect' => [
            'controller' => AdminMediaTypeDetectController::class,
            'portals' => [
                'admin' => [
                    ['post', 'media-type/detect', 'detect', 'media-type.detect'],
                ],
            ],
        ],

        'admin-multi-language' => [
            'controller' => AdminMultiLanguageController::class,
            'portals' => [
                'admin' => [
                    ['post', '/locale', 'locale'],
                ],
            ],
        ],

        'admin-admin-user' => [
            'controller' => AdminAdminUserController::class,
            'portals' => [
                'admin' => [
                    ['resource', 'auth/users', ['names' => ['index' => 'auth.users.index', 'create' => 'auth.users.create', 'store' => 'auth.users.store', 'show' => 'auth.users.show', 'edit' => 'auth.users.edit', 'update' => 'auth.users.update', 'destroy' => 'auth.users.destroy'], 'all_verbs' => 'Full resource of a platform-admin screen: its verbs are gated by the group\'s admin.rbac and EnforceResourcePermission (the controller\'s permission_name), not narrowed on the route.']],
                ],
            ],
        ],

        'admin-role-new' => [
            'controller' => AdminRoleControllerNew::class,
            'portals' => [
                'admin' => [
                    ['resource', 'auth/roles', ['all_verbs' => 'Full resource of a platform-admin screen: its verbs are gated by the group\'s admin.rbac and EnforceResourcePermission (the controller\'s permission_name), not narrowed on the route.']],
                    ['get', '/permissions/category/{category}', 'getPermissionsByCategory'],
                ],
            ],
        ],

        'admin-permission' => [
            'controller' => AdminPermissionController::class,
            'portals' => [
                'admin' => [
                    ['resource', 'auth/permissions', ['all_verbs' => 'The permissions are the base\'s own list: a role picks from them. The write verbs stay routed (the panel registers them) and the controller refuses each with 403, so nothing is created, edited or deleted.']],
                ],
            ],
        ],

        'admin-app-feature' => [
            'controller' => AdminAppFeatureController::class,
            'portals' => [
                'admin' => [
                    ['get', 'app-features-preview', 'preview', 'app-features.preview'],
                    ['post', 'app-features/toggle-status', 'toggleFeatureStatus', 'app-features.toggle-status'],
                    ['post', 'app-features/toggle-setting', 'toggleSetting', 'app-features.toggle-setting'],
                    ['post', 'app-features/toggle-aggregate', 'toggleAggregate', 'app-features.toggle-aggregate'],
                    ['get', 'app-features', 'index', 'app-features.index'],
                ],
            ],
        ],

        'admin-user' => [
            'controller' => AdminUserController::class,
            'portals' => [
                'admin' => [
                    ['resource', 'users', ['names' => ['index' => 'users', 'show' => 'users.show'], 'all_verbs' => 'Full resource of a platform-admin screen: its verbs are gated by the group\'s admin.rbac and EnforceResourcePermission (the controller\'s permission_name), not narrowed on the route.']],
                    ['post', '/add-user', 'addUser'],
                ],
            ],
        ],

        // the profile writes that belong to a feature, moved out of the users screen (same URL, name, middleware and gate)

        // the sign-in history of devices: the base's (every login writes it); moved from a feature with the same url, route names and permission
        'admin-user-devices-histories' => [
            'controller' => \App\Admin\Controllers\UserDevicesHistoryController::class,
            'portals' => [
                'admin' => [
                    ['resource', 'user-devices-histories', ['only' => ['index', 'show'], 'reason' => 'The device history is read-only: nothing is stored, edited or deleted from the panel.']],
                ],
            ],
        ],

        // سجل مكافآت المستخدمين: the reward engine's ledger (reward_grants), read-only
        'admin-user-rewards-history' => [
            'controller' => \App\Admin\Controllers\UserRewardsHistoryController::class,
            'portals' => [
                'admin' => [
                    ['resource', 'user-rewards-history', ['only' => ['index'], 'reason' => 'The user rewards history is a ledger: nothing is stored, edited or deleted from the panel.']],
                ],
            ],
        ],

        'admin-user-statistics' => [
            'controller' => AdminUserStatisticsController::class,
            'portals' => [
                'admin' => [
                    ['resource', 'user-statistics', ['only' => ['index'], 'reason' => 'a read-only statistics page: UserStatisticsController has an index action and no other']],
                ],
            ],
        ],

        'admin-delete-account' => [
            'controller' => AdminDeleteAccountController::class,
            'portals' => [
                'admin' => [
                    ['resource', 'delete-accounts', ['all_verbs' => 'Full resource of a platform-admin screen: its verbs are gated by the group\'s admin.rbac and EnforceResourcePermission (the controller\'s permission_name), not narrowed on the route.']],
                ],
            ],
        ],

        'admin-all-statistic' => [
            'controller' => AdminAllStatisticController::class,
            'portals' => [
                'admin' => [
                    ['get', '/', 'index', 'home'],
                    ['post', 'dashboard-sections', 'saveSections', 'dashboard-sections'],
                    ['group', ['prefix' => 'statistics', 'as' => 'statistics.'], [
                        ['get', 'comparison-user-signup', 'comparisonUserSignUp'],
                        ['get', 'stats-data', 'getStatsData'],
                        ['get', 'overview-users', 'getOverviewUsers'],
                        ['get', 'users-online-stats', 'onlineStats', 'users.online.stats'],
                        ['get', 'bundle', 'dashboardBundle', 'bundle'],
                    ]],
                    // the data endpoints of the dashboard's cards are the features' own (their Routes/admin.php, App\Admin\Support\DashboardCardRoutes)
                ],
            ],
        ],

        'admin-page' => [
            'controller' => AdminPageController::class,
            'portals' => [
                'admin' => [
                    ['resource', 'pages', ['all_verbs' => 'Full resource of a platform-admin screen: its verbs are gated by the group\'s admin.rbac and EnforceResourcePermission (the controller\'s permission_name), not narrowed on the route.']],
                ],
            ],
        ],

        'admin-menu-order' => [
            'controller' => AdminMenuController::class,
            'portals' => [
                'admin' => [
                    ['post', 'auth/menu/move', 'move', 'auth.menu.move'],
                    ['post', 'auth/menu/{id}/restore', 'restore', 'auth.menu.restore', null, ['where' => ['id' => '[0-9]+']]],
                ],
            ],
        ],

        'admin-account-settings' => [
            'controller' => \App\Admin\Controllers\AccountSettingsController::class,
            'portals' => [
                'admin' => [
                    // the restore period setting (checks its own permission in the controller); the page lists the reasons, which keep delete-accounts
                    ['post', 'account-settings/restore-period', 'savePeriod', 'account-settings.restore-period'],
                    ['get', 'account-settings', 'index', 'account-settings'],
                ],
            ],
        ],

        'admin-trashed-user-account' => [
            'controller' => AdminTrashedUserAccountController::class,
            'portals' => [
                'admin' => [
                    // the button that brings one deleted account back (checks its own permission in the controller)
                    ['post', 'trashed-users/{id}/restore', 'restore', 'trashed-users.restore'],
                    ['resource', 'trashed-users', ['all_verbs' => 'Full resource of a platform-admin screen: its verbs are gated by the group\'s admin.rbac and EnforceResourcePermission (the controller\'s permission_name), not narrowed on the route.']],
                ],
            ],
        ],

        'admin-app-default-screen-settings' => [
            'controller' => AdminAppDefaultScreenSettingsController::class,
            'portals' => [
                'admin' => [
                    ['get', 'default-app-screen-settings', 'index'],
                    ['post', 'default-app-screen', 'store'],
                ],
            ],
        ],

        'admin-ban' => [
            'controller' => AdminBanController::class,
            'portals' => [
                'admin' => [
                    ['get', '/bans', 'index'],
                    ['get', '/bans/lookup', 'lookupUser'],
                    ['post', 'custom-delete-ban', 'deleteBan'],
                ],
            ],
        ],

        'admin-language' => [
            'controller' => AdminLanguageController::class,
            'portals' => [
                'admin' => [
                    ['group', ['prefix' => 'languages'], [
                        ['get', '/', 'index'],
                        ['get', '/create', 'create'],
                        ['post', '/', 'store'],
                        ['get', '/{id}', 'showLanguage', null, null, ['where' => ['id' => '[0-9]+']]],
                        ['get', '/{id}/edit', 'edit', null, null, ['where' => ['id' => '[0-9]+']]],
                        ['post', '/{id}/make-default', 'makeDefault', null, null, ['where' => ['id' => '[0-9]+']]],
                        ['post', '/{id}/enabled', 'toggleEnabled', null, null, ['where' => ['id' => '[0-9]+']]],
                        ['post', '/{id}/delete', 'destroyLanguage', null, null, ['where' => ['id' => '[0-9]+']]],
                        ['post', '/{id}/restore', 'restoreLanguage', null, null, ['where' => ['id' => '[0-9]+']]],
                        ['put', '/{id}', 'update', null, null, ['where' => ['id' => '[0-9]+']]],
                    ]],
                ],
            ],
        ],

        'admin-translations' => [
            'controller' => AdminTranslationController::class,
            'portals' => [
                'admin' => [
                    // every action checks its own translations gate inside the controller (abort 403); none is a resource verb
                    ['group', ['prefix' => 'translations'], [
                        ['get', '/', 'home'],
                        ['post', '/value', 'saveValue'],
                        ['get', '/export', 'export'],
                        ['get', '/import', 'importForm'],
                        ['post', '/import', 'import'],
                        ['get', '/report/{name}', 'report', null, null, ['where' => ['name' => '[A-Za-z0-9]{24}\.(xlsx|csv)']]],
                    ]],
                ],
            ],
        ],

        'admin-setting' => [
            'controller' => AdminSettingController::class,
            'portals' => [
                'admin' => [
                    ['get', 'third-party-settings', 'thirdParty', 'admin.settings.third-party'],
                    ['resource', 'settings', ['only' => ['index'], 'names' => 'admin.settings', 'reason' => 'The settings page is its index; the controller has no form behind a store, show, edit or destroy, and a save goes through the settings saver route.']],
                    ['post', 'save_image', 'save_image', 'save_image'],
                ],
            ],
        ],

        'admin-notifications-templates' => [
            'controller' => AdminNotificationsTemplatesController::class,
            'portals' => [
                'admin' => [
                    ['resource', 'notification-templates', ['all_verbs' => 'Full resource of a platform-admin screen: its verbs are gated by the group\'s admin.rbac and EnforceResourcePermission (the controller\'s permission_name), not narrowed on the route.']],
                    ['put', 'notification-templates/{id}/switch/{which}', 'switchChannel', 'notification-templates.switch', null, ['where' => ['id' => '[0-9]+', 'which' => 'enabled|in_app|email']]],
                    ['post', 'notification-templates/{id}/email-preview', 'emailPreview', 'notification-templates.email-preview', null, ['where' => ['id' => '[0-9]+']]],
                ],
            ],
        ],

        // The Task Queue screen under "For Developers": a page and the JSON the page polls. AdminRbacGuard::OPS_SUPER_ONLY holds the path
        // 'queue-monitor', so it opens for a platform admin (the administrator role) and answers 403 to every other staff account.
        'admin-queue-monitor' => [
            'controller' => AdminQueueMonitorController::class,
            'portals' => [
                'admin' => [
                    ['get', 'queue-monitor', 'monitorPage', 'queue-monitor'],
                    ['get', 'queue-monitor/status', 'queueStatus', 'queue-monitor.status'],
                ],
            ],
        ],

        // Kit Library (Dashboard Elements) under "For Developers": a page of the kit's pieces. AdminRbacGuard::OPS_SUPER_ONLY holds 'kit-library', so only a
        // platform admin opens it.
        'admin-kit-library' => [
            'controller' => \App\Admin\Controllers\KitLibraryController::class,
            'portals' => [
                'admin' => [
                    ['get', 'kit-library', 'index', 'kit-library'],
                ],
            ],
        ],

        // App Kit Library under "For Developers": the switch that shows the kit library row in the app's Me page (platform admin only, like the panel's)
        'admin-app-kit-library' => [
            'controller' => \App\Admin\Controllers\AppKitLibraryController::class,
            'portals' => [
                'admin' => [
                    ['get', 'app-kit-library', 'index', 'app-kit-library'],
                    ['post', 'app-kit-library', 'save', 'app-kit-library.save'],
                ],
            ],
        ],

        // each staff member's own page: which notifications of the panel reach them (no permission: it is their own choice)
        'admin-my-notifications' => [
            'controller' => AdminMyNotificationSettingsController::class,
            'portals' => [
                'admin' => [
                    ['get', 'my-notifications', 'show', 'my-notifications'],
                    ['post', 'my-notifications', 'save', 'my-notifications.save'],
                ],
            ],
        ],

        'admin-notification-settings' => [
            'controller' => AdminNotificationSettingsController::class,
            'portals' => [
                'admin' => [
                    ['post', 'notification-settings/provider', 'saveProvider', 'notification-settings.provider'],
                    ['post', 'notification-settings/save', 'save', 'notification-settings.save'],
                    // a test push goes to a device of the admin's choosing: five a minute per admin
                    ['group', ['middleware' => 'throttle:panel-test-send'], [
                        ['post', 'notification-settings/test', 'test', 'notification-settings.test'],
                    ]],
                ],
            ],
        ],

        'admin-mail-settings' => [
            'controller' => AdminMailSettingsController::class,
            'portals' => [
                'admin' => [
                    ['post', 'mail-settings/save', 'save', 'mail-settings.save'],
                    // a test email goes to an address of the admin's choosing: five a minute per admin, so the screen is not a mail cannon
                    ['group', ['middleware' => 'throttle:panel-test-send'], [
                        ['post', 'mail-settings/test', 'test', 'mail-settings.test'],
                    ]],
                ],
            ],
        ],

        'admin-pusher-settings' => [
            'controller' => AdminPusherSettingsController::class,
            'portals' => [
                'admin' => [
                    // the test asks Pusher with the saved keys: five a minute per admin
                    ['group', ['middleware' => 'throttle:panel-test-send'], [
                        ['post', 'pusher-settings/test', 'test', 'pusher-settings.test'],
                    ]],
                ],
            ],
        ],

        'admin-app-http-s-dashboard-notification-admin-notification' => [
            'controller' => AdminAppHttpControllersDashboardNotificationAdminNotificationController::class,
            'portals' => [
                'admin' => [
                    ['group', ['prefix' => 'notifications'], [
                        ['get', 'count', 'count'],
                        ['get', 'list', 'list'],
                        ['post', 'mark-as-read/{id}', 'markAsRead'],
                        ['post', 'mark-all-read', 'markAllRead'],
                        ['get', 'grid', 'index', 'notifications.grid', AdminNotificationController::class],
                        ['get', '{id}', 'show', 'notifications.show'],
                    ]],
                ],
            ],
        ],

    ],
];

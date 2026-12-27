<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The agency application form and the Agencies panel section, while the
 * application_forms add-on (Modules/Form) is not installed.
 *
 * The app's Create Agency button asks GET /api/form-list?type=host_agency
 * and opens the returned link in a web view; with no Forms module that
 * route answered 404, the button showed its loading dialog and stayed on
 * the same screen with no error. The request data itself already lives
 * here: a pending agency is agencies.status = 0 with an additional_infos
 * row at status 0, decided in the panel by AcceptAgencyAction /
 * RefuseAgencyAction (RequestAgencyController). This bridge serves that
 * same application form (name, phone, email, country, platform, hosts,
 * earnings, national-id pictures, video) and writes exactly those rows,
 * only while no Modules/Form exists, so installing the add-on later
 * takes the routes back.
 *
 * It also plants the Agencies section the agencies feature.json declares
 * (panel_menu) plus the Request Agencies page: the feature installer
 * that plants panel rows never completes on this host (its marker/lock
 * live on the unwritable container disk), so the section never appeared
 * in the panel although the feature is open.
 */
final class AgencyApplicationBridge
{
    public static function active(): bool
    {
        return is_dir(base_path('Modules/AgencyApp')) && ! is_dir(base_path('Modules/Form'));
    }

    /** GET /api/form-list?type=host_agency, in the app's BaseResponse shape. */
    public static function formList(Request $request): array
    {
        $type = (string) $request->query('type', '');
        $data = $type === 'host_agency'
            ? [['form_type' => 'host_agency', 'link' => '/agency-application']]
            : [];

        return ['success' => true, 'message' => 'success', 'data' => $data];
    }

    /** The signed-in app user behind ?token= (the web view carries it). */
    public static function userFromToken(Request $request): ?object
    {
        $token = (string) ($request->query('token') ?? $request->input('token') ?? '');
        if ($token === '' || ! class_exists(\Laravel\Sanctum\PersonalAccessToken::class)) {
            return null;
        }
        $accessToken = \Laravel\Sanctum\PersonalAccessToken::findToken($token);

        return $accessToken?->tokenable;
    }

    /**
     * Store one application as the pending rows the panel decides on.
     *
     * @return array{ok:bool,message:string}
     */
    public static function submit(Request $request, object $user): array
    {
        $name = trim((string) $request->input('name', ''));
        if ($name === '') {
            return ['ok' => false, 'message' => 'Agency name is required'];
        }
        if (! Schema::hasTable('agencies') || ! Schema::hasTable('additional_infos')) {
            return ['ok' => false, 'message' => 'Agency applications are not available'];
        }
        $pending = DB::table('agencies')
            ->where('app_owner_id', $user->id)
            ->where('status', 0)
            ->exists();
        if ($pending) {
            return ['ok' => false, 'message' => 'You already have a pending agency application'];
        }
        $owns = DB::table('agencies')->where('app_owner_id', $user->id)->where('status', 1)->exists();
        if ($owns) {
            return ['ok' => false, 'message' => 'You already own an agency'];
        }

        $img = self::storeUpload($request, 'img', 'images/agencies');
        $agencyId = DB::transaction(function () use ($request, $user, $name, $img) {
            $agency = self::onlyColumns('agencies', [
                'name' => $name,
                'notice' => trim((string) $request->input('notice', '')) ?: 'notice',
                'phone' => trim((string) $request->input('phone', '')),
                'img' => $img,
                'contents' => trim((string) $request->input('contents', '')),
                'status' => 0,
                'type' => 1,
                'app_owner_id' => $user->id,
                'owner_id' => $user->id,
                'country_id' => $request->input('country_id') ?: ($user->country_id ?? null),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $agencyId = DB::table('agencies')->insertGetId($agency);

            DB::table('additional_infos')->insert(self::onlyColumns('additional_infos', [
                'agency_id' => $agencyId,
                'owner_id' => $user->id,
                'user_id' => $request->input('referrer_id') ?: null,
                'gmail' => trim((string) $request->input('gmail', '')) ?: null,
                'country_id' => $request->input('country_id') ?: ($user->country_id ?? null),
                'history_app_info' => trim((string) $request->input('history_app_info', '')) ?: null,
                'salary' => $request->input('salary') !== null && $request->input('salary') !== '' ? (int) $request->input('salary') : null,
                'host' => $request->input('host') !== null && $request->input('host') !== '' ? (int) $request->input('host') : null,
                'video' => self::storeUpload($request, 'video', 'videos/agencies'),
                'face_image_nationalId' => self::storeUpload($request, 'face_image_nationalId', 'images/agencies'),
                'back_image_nationalId' => self::storeUpload($request, 'back_image_nationalId', 'images/agencies'),
                'status' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]));

            return $agencyId;
        });

        return ['ok' => true, 'message' => 'Your agency application was sent for review (#' . $agencyId . ')'];
    }

    /** An uploaded file into durable storage; the stored path the panel reads. */
    private static function storeUpload(Request $request, string $field, string $dir): ?string
    {
        $file = $request->file($field);
        if ($file === null || ! $file->isValid()) {
            return null;
        }
        $name = bin2hex(random_bytes(8)) . '.' . strtolower($file->getClientOriginalExtension() ?: 'bin');
        $path = $dir . '/' . $name;
        DurableUploads::put($path, (string) file_get_contents($file->getRealPath()));

        return $path;
    }

    /** @param array<string,mixed> $values @return array<string,mixed> */
    private static function onlyColumns(string $table, array $values): array
    {
        $columns = Schema::getColumnListing($table);

        return array_intersect_key($values, array_flip($columns));
    }

    /**
     * Plant the Agencies panel section (feature.json panel_menu) and the
     * Request Agencies page, insert-if-missing, granted to the
     * administrator role. Runs once per process; every write is guarded
     * by existence, so an admin's own menu arrangement is never touched.
     */
    public static function plantPanelMenu(): void
    {
        static $done = false;
        if ($done || ! self::active()) {
            return;
        }
        $done = true;
        try {
            if (! Schema::hasTable('admin_menu')) {
                return;
            }
            $children = [
                ['Host Agencies', 'agencies', 'browse-agency'],
                ['Request Agencies', 'request-agencies', 'browse-request-agencies'],
                ['Host Agencies Earnings', 'host-agency-earnings', 'browse-host-agency-earnings'],
                ['Hosts', 'ag/users', 'browse-hosts'],
                ['Host Earnings', 'host-earnings', 'browse-host-earnings'],
                ['Join Requests', 'agency_join_requests', 'browse-agencies-join-requests'],
                ['Agencies & Hosts Reports', 'reports', 'browse-reports'],
                ['Agency Settings', 'agency-settings', 'browse-agency-settings'],
            ];
            $section = DB::table('admin_menu')
                ->where('parent_id', 0)->where('title', 'Agencies')->whereNull('uri')->first();
            $sectionId = $section !== null ? (int) $section->id : (int) DB::table('admin_menu')->insertGetId([
                'parent_id' => 0,
                'order' => (int) DB::table('admin_menu')->where('parent_id', 0)->max('order') + 1,
                'title' => 'Agencies',
                'icon' => 'fa-building',
                'uri' => null,
                'permission' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $menuIds = [$sectionId];
            foreach ($children as [$title, $uri, $permission]) {
                $row = DB::table('admin_menu')->where('uri', $uri)->first();
                $menuIds[] = $row !== null ? (int) $row->id : (int) DB::table('admin_menu')->insertGetId([
                    'parent_id' => $sectionId,
                    'order' => (int) DB::table('admin_menu')->where('parent_id', $sectionId)->max('order') + 1,
                    'title' => $title,
                    'icon' => 'fa-circle-o',
                    'uri' => $uri,
                    'permission' => $permission,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                self::ensurePermission($permission, $title);
            }
            foreach (['accept-agency-request-agencies', 'refuse-agency-request-agencies'] as $permission) {
                self::ensurePermission($permission, $permission);
            }
            self::grantAdministrator($menuIds, array_merge(
                array_column($children, 2),
                ['accept-agency-request-agencies', 'refuse-agency-request-agencies']
            ));
        } catch (\Throwable $e) {
            // The panel menu must never take the app down with it.
        }
    }

    private static function ensurePermission(string $slug, string $name): void
    {
        if (! Schema::hasTable('admin_permissions')) {
            return;
        }
        if (! DB::table('admin_permissions')->where('slug', $slug)->exists()) {
            DB::table('admin_permissions')->insert([
                'name' => $name,
                'slug' => $slug,
                'http_method' => '',
                'http_path' => '',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    /**
     * @param list<int> $menuIds
     * @param list<string> $permissionSlugs
     */
    private static function grantAdministrator(array $menuIds, array $permissionSlugs): void
    {
        if (! Schema::hasTable('admin_roles')) {
            return;
        }
        $roleId = DB::table('admin_roles')->where('slug', 'administrator')->value('id');
        if ($roleId === null) {
            return;
        }
        if (Schema::hasTable('admin_role_menu')) {
            foreach ($menuIds as $menuId) {
                DB::table('admin_role_menu')->insertOrIgnore([
                    'role_id' => $roleId,
                    'menu_id' => $menuId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
        if (Schema::hasTable('admin_role_permissions') && Schema::hasTable('admin_permissions')) {
            $permissionIds = DB::table('admin_permissions')->whereIn('slug', $permissionSlugs)->pluck('id');
            foreach ($permissionIds as $permissionId) {
                DB::table('admin_role_permissions')->insertOrIgnore([
                    'role_id' => $roleId,
                    'permission_id' => $permissionId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }
}

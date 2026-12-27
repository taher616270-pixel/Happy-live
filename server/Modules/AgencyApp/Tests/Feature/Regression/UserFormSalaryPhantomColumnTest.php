<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use Tests\Feature\Regression\RegressionTestCase;

use App\Models\Admin;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use ReflectionClass;
use Tests\Concerns\DetectsAdminExceptionPanel;

/**
 * users.salary was added by 2023_06_03_211311_add_salary_to_users and dropped
 * again by 2025_09_21_080312_edit_columns_in_users_table, and stayed bound as a
 * writable field on seven admin forms afterwards.
 *
 * Verified at the model level against a real schema:
 *
 *     $user->salary = 0; $user->save();
 *     SQLSTATE[42S22]: Column not found: 1054 Unknown column 'salary' in 'field list'
 *
 * Two of the seven - ReportUserController and UserSettingController - bound it
 * without ->disable(), so a browser really did post it and Save really did die.
 * The other five carried ->disable(), which stops the field being posted at all:
 * protection by accident, one attribute away from the same fault, which is why
 * every one still standing is locked below rather than only the live one.
 * UserSettingController (the Balance Correction screen) was removed by the owner
 * on 11-14, and the family members screen has no form() any more (checked
 * again if one comes back), so five are locked and report_user is the live
 * screen left.
 *
 * Nothing was visible on render. Form::decimal() on a missing attribute renders
 * an empty input and the page answers 200, so a status-code test passes on the
 * broken screen.
 *
 * The root was the mutator, not the fields - see
 * test_the_user_salary_mutator_stays_removed.
 *
 * Why this guard is narrow, and stays narrow
 * ------------------------------------------
 * The first version of this file tried to be general: build every form through
 * reflection, assign to each field the way Encore\Admin\Form does, and assert the
 * resulting attribute bag names only real columns. It was abandoned after being
 * run, for two independent reasons, both worth recording so it is not rebuilt.
 *
 * 1. It could not build the forms. Six of the seven controllers call
 *    $form->isEditing(), which is
 *
 *        Str::endsWith(request()->route()->getName(), ['.edit', '.update'])
 *
 *    (Encore\Admin\Form:1342), and AgencyControllers\UserController:450 then
 *    reads request()->route('user') and findOrFail()s it. Outside a routed
 *    request, request()->route() is null: "Call to a member function getName()
 *    on null". Fabricating a route object, a route parameter and a portal scope
 *    to get past that would have made the guard assert against a form that
 *    production never builds, and would break again the next time a controller
 *    reached into the request for something else.
 *
 * 2. Its rule was wrong anyway. AgencyControllers\UserController:489 binds
 *    $form->hidden('oldCoinBalance') as a form-local helper - the saving() callback
 *    compares it against the original to detect tampering with `coin_balance`. It is not a
 *    column, so the general rule flagged it. Measured, it is harmless:
 *
 *        $user->oldCoinBalance = 0; $user->save();   -> returns true, emits no UPDATE
 *        PUT /admin/ag/users/{id}                -> oldCoinBalance absent from the SQL
 *
 *    (contrast $user->salary = 0, which does reach the UPDATE and does throw
 *    1054). So the general guard failed a screen that saves perfectly well, and
 *    making it pass would have meant encoding exactly which non-column
 *    attributes the stack silently drops - undocumented behaviour that would
 *    rot.
 *
 * A guard that fails on a working screen gets switched off, and then it protects
 * nothing. What is left here is the part that is unambiguous: the columns stay
 * dropped, the mutator stays deleted, no User form re-binds the field, and the
 * screen that was actually live still opens. The equivalent write-path
 * proof for the agency side, where the forms build without a request, lives in
 * AgencyRequestFormPhantomColumnTest and drives a real PUT.
 */
class UserFormSalaryPhantomColumnTest extends RegressionTestCase
{
    use DetectsAdminExceptionPanel;

    /** Every admin form bound to App\Models\User that carried the salary field. */
    private const USER_FORM_CONTROLLERS = [
        \Modules\AgencyApp\Http\Controllers\Admin\AgencyControllers\UserController::class,
        \Modules\AgencyApp\Http\Controllers\Admin\FreeUserController::class,
        \Modules\AgencyApp\Http\Controllers\Admin\ReportUserController::class,
        \Modules\AgencyApp\Http\Controllers\Admin\Screens\Portal\CountryPortalAgencyUserController::class,
        \Modules\AgencyApp\Http\Controllers\Admin\Screens\Portal\RegionPortalAgencyUserController::class,
    ];

    /** Carried the field once and has no form() now (its create/edit/update answer 404); checked the same way if a form comes back. */
    private const FORMLESS_USER_CONTROLLERS = [
        \Modules\Family\Http\Controllers\web\UserFamilyController::class,
    ];

    // ---- the premise -------------------------------------------------------

    public function test_the_dropped_salary_columns_are_still_dropped(): void
    {
        $this->assertFalse(
            Schema::hasColumn('users', 'salary'),
            'users.salary is back. It was dropped in 2025_09_21_080312_edit_columns_in_users_table '
            . 'and replaced by an accessor over the wallet; two sources for one number is the bug '
            . 'that drop closed.'
        );

        $this->assertFalse(
            Schema::hasColumn('agencies', 'salary'),
            'agencies.salary is back. Dropped in 2025_08_17_081025_remove_salary_from_agencies_table.'
        );
    }

    // ---- the root ----------------------------------------------------------

    /**
     * User::setSalaryAttribute() was the root, not the seven form fields.
     *
     * It took no argument, ignored the assigned value, recomputed from
     * user_target_earnings and wrote $this->attributes['salary'] - a column that no
     * longer exists - so any assignment to $user->salary poisoned the next save.
     * User::$guarded is ['id'] only, so a mass-assign carrying a 'salary' key
     * did it too, not just a form field.
     *
     * It had no legitimate caller left: no "$user->salary =" anywhere in the
     * tree, and its one mass-assign path - UserService::create(), reachable only
     * from Api\V1\UserController@create - has no route pointing at it.
     *
     * Agency::setSalaryAttribute() and ShippingAgency::setSalaryAttribute() are
     * deliberately NOT asserted gone: they still have live callers
     * (Modules/AgencyApp/Repositories/AgencyRepository.php:326 and
     * ShippingAgencyRepository.php:298 assign $agency->salary for
     * serialisation), so removing those is a separate decision.
     */
    public function test_the_user_salary_mutator_stays_removed(): void
    {
        $this->assertFalse(
            method_exists(User::class, 'setSalaryAttribute'),
            'User::setSalaryAttribute() is back. It writes attributes[salary], a column dropped in '
            . '2025_09_21_080312_edit_columns_in_users_table, so every save of a model it touched '
            . 'died with 1054.'
        );

        $this->assertTrue(
            \App\Support\UserExtensions::hasAttribute('salary'),
            'The wallet registers no salary read on the user (UserExtensions) any more. That is the wallet-backed READ, and the panel, the '
            . 'exports and the API resources all depend on it; only the writer was the defect.'
        );
    }

    /**
     * App\Exports\AgenciesExport: no caller anywhere in the tree, a select()
     * naming agencies.monthly_target - a column no migration has ever created -
     * headings() that did not line up with the columns it did select, and the
     * agency password hash among them. Deleted rather than repaired.
     */
    public function test_the_orphan_agencies_export_stays_deleted(): void
    {
        $this->assertFalse(
            class_exists('App\Exports\AgenciesExport'),
            'App\Exports\AgenciesExport is back. It had no callers, selected a column that does not '
            . 'exist, and exported agencies.password.'
        );
    }

    // ---- the recurrence lock ----------------------------------------------

    /**
     * Read out of the source rather than off a built Form, because these forms
     * cannot be built outside a routed request - see the class docblock. That
     * misses a field whose name is computed at runtime, which is a false
     * negative and never a false alarm.
     */
    public function test_no_user_bound_admin_form_binds_the_dropped_salary_column(): void
    {
        $controllers = self::USER_FORM_CONTROLLERS;
        foreach (self::FORMLESS_USER_CONTROLLERS as $controller) {
            if (method_exists($controller, 'form')) {
                $controllers[] = $controller;
            }
        }

        foreach ($controllers as $controller) {
            $fields = $this->formFieldNames($controller);

            $this->assertNotEmpty(
                $fields,
                $controller . '::form() yielded no field literals, so this guard proved nothing for '
                . 'it. If the form now builds its fields dynamically, this guard needs rewriting.'
            );

            $this->assertNotContains(
                'salary',
                $fields,
                $controller . '::form() binds "salary" again. users.salary was dropped in '
                . '2025_09_21_080312_edit_columns_in_users_table, so Encore\Admin\Form puts a column '
                . 'that does not exist into the UPDATE and MySQL answers 1054 on Save - while the '
                . 'screen still renders 200. Salary is read-only now: App\Models\User::getSalaryAttribute '
                . 'serves it from the wallet, and $show->field(\'salary\') is the supported way to display it.'
            );
        }
    }

    // ---- the screen that bound it without ->disable() ----------------------

    /**
     * admin/report_user carries the 'web-agency-feature' middleware, which is
     * Modules\AgencyApp\Http\Middleware\WebAgencyFeatureEnable and reads a bare
     * Cache::get('host_agency') - a runtime flag with no database behind it,
     * written only when an admin saves the App Features screen
     * (AppFeatureController:280). Absent, it abort(403)s.
     *
     * RegressionTestCase::setUp() flushes the cache before every test, so the flag
     * has to be set here. That is the screen's real precondition and not a
     * workaround: on a live server the same flush - a deploy, a cache:clear -
     * takes this screen down until somebody re-saves that page.
     */
    public function test_report_user_edit_screen_renders(): void
    {
        $this->loginAsPlatformAdmin();

        Cache::put('host_agency', 1);

        $user = $this->makeUser();

        // device_token, not vip: the form draws a field only where its column is on this server, and users.vip is the VIP feature's
        // column (absent without it); device_token is the base's own (database/schema/users-columns.json). Not agency_id either: the
        // roles card (55f7674e20, 11-14) shows it read-only, an agency is joined and left by the membership's rules, never typed here
        $page = $this->assertScreenRendered('/admin/report_user/' . $user->id . '/edit', 'name="device_token"');
        $this->assertStringNotContainsString('name="agency_id"', $page, 'agency_id is shown on this form, never an input');
    }

    // ---- helpers -----------------------------------------------------------

    /**
     * The field names a controller's form() binds, read from its source.
     *
     * Resolved through ReflectionMethod rather than by scanning the class file
     * for "function form(": since 2026-09-03 the two portal AgencyUserControllers
     * inherit form() from Modules\AgencyApp\Http\Controllers\Admin\Concerns\AgencyUserPortalTrait,
     * so it is simply not in their own file any more. The file-scanning version
     * failed loudly on that, which is the good outcome - the alternative shape
     * of this bug is a guard that finds nothing, reports nothing and silently
     * stops covering a screen. ReflectionMethod follows the method to whichever
     * file really declares it (class, parent or trait), so an extraction can
     * never quietly drop a controller out of this guard's reach again.
     *
     * getStartLine()/getEndLine() give the exact body, which also removes the
     * old brace-matching walk: a $form-> call in another method cannot leak in
     * because another method is never inside those bounds.
     *
     * Read out of the source rather than off a built Form, because these forms
     * cannot be built outside a routed request - see the class docblock. That
     * misses a field whose name is computed at runtime, which is a false
     * negative and never a false alarm.
     */
    private function formFieldNames(string $controller): array
    {
        $this->assertTrue(
            method_exists($controller, 'form'),
            $controller . ' has no form() method to read.'
        );

        $method = new \ReflectionMethod($controller, 'form');
        $file   = $method->getFileName();

        $this->assertNotFalse($file, $controller . '::form() has no source file to read.');

        $lines = file($file);
        $body  = implode('', array_slice(
            $lines,
            $method->getStartLine() - 1,
            $method->getEndLine() - $method->getStartLine() + 1
        ));

        // $form->text('name', ...), and the user report's own helpers that declare a field only where its column is present:
        // self::field($form, 'text', 'name', ...) and $this->balanceField($form, 'coin_balance', ...)
        preg_match_all('/\$form->[a-zA-Z0-9_]+\(\s*[\'"]([a-zA-Z0-9_.]+)[\'"]/', $body, $direct);
        preg_match_all('/(?:self|static)::field\(\s*\$form\s*,\s*[\'"][a-zA-Z0-9_]+[\'"]\s*,\s*[\'"]([a-zA-Z0-9_.]+)[\'"]/', $body, $declared);
        preg_match_all('/->balanceField\(\s*\$form\s*,\s*[\'"]([a-zA-Z0-9_.]+)[\'"]/', $body, $balances);

        return array_values(array_unique(array_merge($direct[1], $declared[1], $balances[1])));
    }

    /**
     * 200 is not enough: Form::render() hands a failure to
     * admin::partials.exception and the page still answers 200 with a full
     * layout, so assert the panel is absent AND the form body is really there.
     */
    private function assertScreenRendered(string $path, string $mustContain): string
    {
        config(['app.debug' => true]);

        $response = $this->get($path);

        $this->assertSame(200, $response->getStatusCode(), $path . ' answered ' . $response->getStatusCode() . '.');

        $this->assertNoAdminExceptionPanel($response, $path);

        $this->assertStringContainsString(
            $mustContain,
            $response->getContent(),
            $path . ' answered 200 with no exception panel, but "' . $mustContain . '" is not on the '
            . 'page - the form did not build.'
        );

        return (string) $response->getContent();
    }

    /**
     * Same shape as the sibling guards, including the http_path=* permission
     * row the /admin group needs: a denial there calls exit, and the run then
     * reports status 0 with no verdict, which reads as a pass.
     */
    private function loginAsPlatformAdmin(): void
    {
        $suffix = uniqid();

        $adminId = DB::table('admin_users')->insertGetId([
            'email'   => 'qa-us-admin-' . $suffix,
            'password'   => bcrypt('x'),
            'name'       => 'QA-US-ADMIN',
            'type'       => 'employee',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $roleId = $this->adminRoleId('administrator');

        DB::table('admin_role_users')->insert([
            'role_id'    => $roleId,
            'user_id'    => $adminId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $permissionId = DB::table('admin_permissions')->insertGetId([
            'name'        => 'All permission ' . $suffix,
            'slug'        => '*-' . $suffix,
            'http_method' => '',
            'http_path'   => '*',
            'created_at'  => now(),
            'updated_at'  => now(),
        ]);

        DB::table('admin_role_permissions')->insert([
            'role_id'       => $roleId,
            'permission_id' => $permissionId,
            'created_at'    => now(),
            'updated_at'    => now(),
        ]);

        $this->actingAs(Admin::find($adminId), 'admin');
    }
}

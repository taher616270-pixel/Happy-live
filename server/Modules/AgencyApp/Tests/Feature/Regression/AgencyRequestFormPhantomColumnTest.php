<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

use App\Models\Admin;
use Modules\AgencyApp\Entities\Agency;
use Encore\Admin\Form;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use ReflectionClass;
use Tests\Concerns\DetectsAdminExceptionPanel;

/**
 * `agencies.monthly_target` has never existed.
 *
 * The only migration that would ever have created it was
 * Modules/FixedTarget/Database/Migrations/2023_12_04_083934_agency_update_table.php,
 * whose up() was commented out line for line — so no database this project has
 * ever provisioned carries the column, meow_qa_test included. That module was
 * retired on 2026-09-02 and the file is gone with it; nothing anywhere creates
 * the column now. Three live admin screens bound it anyway:
 *
 *   Modules/AgencyApp/Http/Controllers/web/RequestAgencyController.php
 *   Modules/AgencyApp/Http/Controllers/web/RequestAgencyFilterationController.php
 *   Modules/AgencyApp/Http/Controllers/Admin/Screens/Portal/CountryPortalRequestAgencyController.php
 *
 * Removed rather than migrated in, because nothing reads it. Its one consumer
 * was the FIXED-target branch of the host salary service, which sat inside a
 * commented block behind a guard that returned TargetType::REGULAR
 * unconditionally — unreachable twice over, and deleted with the module. The
 * only other mention was a select() in App\Exports\AgenciesExport, a class with
 * no callers anywhere in the tree. Adding the column would have resurrected an
 * input an operator can fill in and that no code path ever reads.
 *
 * Where it actually broke
 * -----------------------
 * Not on render. Show::field() on a missing attribute yields null and
 * Form::decimal() on a missing attribute yields an empty input, so all three
 * screens opened 200 and looked healthy — which is why this survived. The
 * failure is on Save:
 *
 *     SQLSTATE[42S22]: Column not found: 1054
 *     Unknown column 'monthly_target' in 'field list'
 *
 * A status-code assertion cannot see that, so the guard below asserts against
 * the built Form's field list and then drives a real update through the route.
 *
 * `salary` was the same defect on the same three forms
 * ---------------------------------------------------
 * agencies.salary was dropped in 2025_08_17_081025_remove_salary_from_agencies_table
 * and is now an accessor over the agency wallet. Agency::setSalaryAttribute()
 * still writes $this->attributes['salary'], so $form->decimal('salary') put the
 * dropped column straight back into the INSERT/UPDATE field list — the identical
 * 1054, on the identical Save button. The read side ($show->field('salary'))
 * goes through the accessor and is correct, so it stays.
 */
class AgencyRequestFormPhantomColumnTest extends AgencyRegressionTestCase
{
    use DetectsAdminExceptionPanel;

    /** Every controller whose form() binds the Agency model on a request screen. */
    private const REQUEST_AGENCY_CONTROLLERS = [
        \Modules\AgencyApp\Http\Controllers\web\RequestAgencyController::class,
        \Modules\AgencyApp\Http\Controllers\web\RequestAgencyFilterationController::class,
    ];

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['admin_users', 'admin_roles', 'admin_role_users', 'admin_permissions', 'admin_role_permissions'] as $t) {
            if (! Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing in the test DB.");
            }
        }
    }

    // ---- the premise -------------------------------------------------------

    /**
     * If this ever fails, someone added the column and the rest of this file
     * needs rereading rather than deleting: the decision was "no reader, no
     * column", not "the column is inconvenient".
     */
    public function test_agencies_carries_no_monthly_target_column(): void
    {
        $this->assertFalse(
            Schema::hasColumn('agencies', 'monthly_target'),
            'agencies.monthly_target exists. No migration in the tree creates it, so it cannot '
            . 'have arrived through migrate — find out where it came from before trusting it.'
        );

        $this->assertFalse(
            Schema::hasColumn('agencies', 'salary'),
            'agencies.salary exists again. It was dropped in '
            . '2025_08_17_081025_remove_salary_from_agencies_table and replaced by an accessor '
            . 'over the agency wallet; two sources for one number is the bug that drop closed.'
        );
    }

    // ---- the durable guard -------------------------------------------------

    /**
     * The assertion that survives a rewrite of the screens: every field on
     * these forms must be writable against `agencies`.
     *
     * Encore\Admin\Form::update() puts one entry in the UPDATE field list per
     * bound field, so a field naming something the table does not have is a
     * guaranteed 1054 the moment anyone presses Save — no matter how healthy
     * the page looked when it opened.
     */
    public function test_every_request_agency_form_field_is_a_real_agencies_column(): void
    {
        $columns = array_map('strtolower', Schema::getColumnListing('agencies'));

        foreach (self::REQUEST_AGENCY_CONTROLLERS as $controller) {
            foreach ($this->formColumns($controller) as $field) {
                $this->assertContains(
                    strtolower($field),
                    $columns,
                    $controller . '::form() binds "' . $field . '", which is not a column of `agencies`. '
                    . 'Encore\Admin\Form::update() will put it in the UPDATE field list and MySQL will '
                    . 'answer 1054. Bind a real column, give Agency a mutator that writes one, or drop the field.'
                );
            }
        }
    }

    /**
     * The read side is allowed to show `salary` — it is an accessor over the
     * agency wallet — so the guard above must not be "fixed" by deleting it
     * from detail() too.
     */
    public function test_the_detail_screens_still_show_the_wallet_backed_salary(): void
    {
        foreach (self::REQUEST_AGENCY_CONTROLLERS as $controller) {
            // detail() may live in a trait the controller uses (the pending list and its history share one: AgencyRequestScreen)
            $source = file_get_contents((new ReflectionClass($controller))->getFileName());
            foreach (class_uses_recursive($controller) as $trait) {
                $source .= file_get_contents((new ReflectionClass($trait))->getFileName());
            }

            $this->assertStringContainsString(
                "\$show->field('salary'",
                $source,
                $controller . ' no longer shows salary. It is a valid read (Agency::getSalaryAttribute '
                . 'over agency_wallets); only the writable form field was the defect.'
            );
        }
    }

    // ---- the screens open --------------------------------------------------

    public function test_admin_request_agencies_edit_screen_renders(): void
    {
        $this->loginAsPlatformAdmin();

        $name     = 'QA-MT-' . uniqid();
        $agencyId = $this->insertAgency(['status' => 0, 'name' => $name]);

        $this->assertScreenRendered('/admin/request-agencies/' . $agencyId . '/edit', 'name="contents"');
        $this->assertScreenRendered('/admin/request-agencies/' . $agencyId, $name);
    }

    public function test_admin_request_agencies_filteration_edit_screen_renders(): void
    {
        $this->loginAsPlatformAdmin();

        $name     = 'QA-MT-' . uniqid();
        $agencyId = $this->insertAgency(['status' => 0, 'name' => $name]);

        $this->assertScreenRendered('/admin/request-agencies-filteration/' . $agencyId . '/edit', 'name="contents"');
        $this->assertScreenRendered('/admin/request-agencies-filteration/' . $agencyId, $name);
    }

    // ---- the screens save --------------------------------------------------

    /**
     * The leg the bug actually lived on. A phantom field reaches MySQL only on
     * submit, so the render tests above pass on the broken code and this one
     * does not.
     *
     * The payload is derived from the form's own field list rather than typed
     * out here: a hand-written body simply omits the phantom keys and sails
     * past the very bug this is meant to catch. Whatever the screen renders is
     * whatever the browser posts.
     */
    public function test_admin_request_agencies_update_persists(): void
    {
        $this->loginAsPlatformAdmin();

        $agencyId = $this->insertAgency(['status' => 0, 'name' => 'QA-BEFORE']);
        $renamed  = 'QA-AFTER-' . uniqid();

        $response = $this->put(
            '/admin/request-agencies/' . $agencyId,
            $this->submissionFor(\Modules\AgencyApp\Http\Controllers\web\RequestAgencyController::class, $renamed)
        );

        $this->assertNotSame(
            500,
            $response->getStatusCode(),
            'PUT /admin/request-agencies/{id} failed. If the message is 1054 Unknown column, a field '
            . 'that is not on `agencies` is bound in form() again.'
        );

        $this->assertSame(
            $renamed,
            DB::table('agencies')->where('id', $agencyId)->value('name'),
            'The update answered without an error but wrote nothing — Encore\Admin\Form::update() '
            . 'swallowed the submission, so this screen is still not saving.'
        );
    }

    // ---- helpers -----------------------------------------------------------

    /**
     * Field column names off the built form. Field::column() returns an array
     * for the multi-column fields, hence the flatten.
     */
    private function formColumns(string $controller): array
    {
        $method = (new ReflectionClass($controller))->getMethod('form');
        $method->setAccessible(true);

        /** @var Form $form */
        $form = $method->invoke(new $controller());

        $columns = [];

        foreach ($form->fields() as $field) {
            // The #140 guard every Form carries: never rendered, never written.
            if ($field->column() === \App\Admin\Support\RequiredOnCreate::COLUMN) {
                continue;
            }

            foreach ((array) $field->column() as $column) {
                $columns[] = $column;
            }
        }

        $this->assertNotEmpty($columns, $controller . '::form() built no fields at all.');

        return $columns;
    }

    /**
     * What the browser posts when Save is pressed on this form: one key per
     * bound field. `img` is left out because it is a file input and nothing is
     * attached.
     */
    private function submissionFor(string $controller, string $name): array
    {
        $payload = array_fill_keys($this->formColumns($controller), '');

        unset($payload['img']);

        return array_merge($payload, [
            'owner_id'         => 0,
            'name'             => $name,
            'notice'           => 'notice',
            'status'           => 'on',
            'old_usd'          => 0,
            'target_usd'       => 0,
            'target_token_usd' => 0,
        ]);
    }

    /**
     * 200 is not enough: Form::render() and Show::render() hand a failure to
     * admin::partials.exception and the page still answers 200 with a normal
     * layout. Assert the panel is absent AND that the content really is on the
     * page.
     */
    private function assertScreenRendered(string $path, string $mustContain): void
    {
        config(['app.debug' => true]);

        $response = $this->get($path);

        $this->assertSame(200, $response->getStatusCode(), $path . ' answered ' . $response->getStatusCode() . '.');

        $this->assertNoAdminExceptionPanel($response, $path);

        $this->assertStringContainsString(
            $mustContain,
            $response->getContent(),
            $path . ' answered 200 with no exception panel, but "' . $mustContain . '" is not on the page — '
            . 'the form or detail body did not build.'
        );
    }

    /**
     * Same shape as the sibling guards, including the http_path='*' permission
     * row the /admin group needs (a denial there calls exit and the run reports
     * status 0, which reads as a pass).
     */
    private function loginAsPlatformAdmin(): void
    {
        $suffix = uniqid();

        $adminId = DB::table('admin_users')->insertGetId([
            'email'   => 'qa-mt-admin-' . $suffix,
            'password'   => bcrypt('x'),
            'name'       => 'QA-MT-ADMIN',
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

    /**
     * type='country' because the portal group carries portal.type:country,sub_country,
     * and the returned id is what the screen scopes on:
     * RequestAgencyController::authorizePendingRequest() matches
     * agencies.bd_id against Auth::user()->id (AuthenticateWeb flips the default
     * guard to 'admin'), so the fixture agency has to name this account.
     *
     * A role of its own rather than 'administrator': the shared super roles
     * short-circuit AdminRbacGuard, and this screen must be reachable by the
     * account type that actually uses it.
     */
    private function loginAsCountryManager(): int
    {
        $suffix = uniqid();

        $adminId = DB::table('admin_users')->insertGetId([
            'email'   => 'qa-mt-country-' . $suffix,
            'password'   => bcrypt('x'),
            'name'       => 'QA-MT-COUNTRY',
            'type'       => 'country',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('admin_role_users')->insert([
            'role_id'    => $this->adminRoleId('qa-mt-country-' . $suffix, ['name' => 'QA MT Country']),
            'user_id'    => $adminId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs(Admin::find($adminId), 'admin');

        return $adminId;
    }
}

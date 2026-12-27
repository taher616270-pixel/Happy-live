<?php

namespace Modules\AgencyApp\Tests\Feature\Admin;

use App\Models\Admin;
use App\Support\UserColumns;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * agencies 1.7.19 (4edc219d5f): the free users' edit form drew the diamonds field, which writes users.total_diamond_received - a column of
 * the levels feature. Where that column is not there every save was a 500 (1054 Unknown column). Switching the levels feature off in the
 * statuses does not take the column out of a test database, so the column is renamed here for the test and put back after it (Karam's
 * probe on 0256970781): the page opens without the field, and a save is stored.
 *
 * DDL commits, so no transaction trait: the class remembers the database and puts every table back when it ends.
 */
class FreeUsersFormWithoutTheLevelsColumnTest extends TestCase
{
    use \Tests\Concerns\LeavesTheDatabaseAsItFoundIt;
    use ProvisionsAdminRbac;

    private const COLUMN = 'total_diamond_received';

    private const AWAY = 'total_diamond_received_qa_away';

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL schema');
        }
        $this->rememberTheDatabase();
        Cache::flush();
    }

    protected function tearDown(): void
    {
        $this->putTheColumnBack();
        parent::tearDown();
    }

    private function putTheColumnBack(): void
    {
        if (\Illuminate\Support\Facades\Schema::hasColumn('users', self::AWAY)) {
            DB::statement('ALTER TABLE `users` RENAME COLUMN `' . self::AWAY . '` TO `' . self::COLUMN . '`');
        }
        UserColumns::flush();
    }

    private function signIn(): void
    {
        $id = (int) DB::table('admin_users')->insertGetId(['email' => 'qa-fulc-' . uniqid() . '@x.test', 'password' => bcrypt('x'), 'name' => 'QA FULC', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        $pid = (int) DB::table('admin_permissions')->insertGetId(['name' => 'All ' . uniqid(), 'slug' => '*-' . uniqid(), 'http_method' => '', 'http_path' => '*', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_user_permissions')->insert(['user_id' => $id, 'permission_id' => $pid, 'created_at' => now(), 'updated_at' => now()]);
        Admin::flushAllCachedPermissions();
        $this->actingAs(Admin::findOrFail($id), 'admin');
    }

    /** every enabled input the edit page drew, at the value it drew (what a browser posts) */
    private function payload(string $html): array
    {
        $dom = new \DOMDocument();
        @$dom->loadHTML($html);
        $xpath = new \DOMXPath($dom);
        $payload = [];
        foreach ($xpath->query('//form//input') as $input) {
            $name = $input->getAttribute('name');
            $type = strtolower($input->getAttribute('type'));
            if ($name === '' || in_array($name, ['_token', '_method'], true) || in_array($type, ['file', 'submit', 'button'], true) || $input->hasAttribute('disabled')) {
                continue;
            }
            if (in_array($type, ['checkbox', 'radio'], true) && ! $input->hasAttribute('checked')) {
                continue;
            }
            $payload[$name] = $input->getAttribute('value');
        }
        foreach ($xpath->query('//form//select') as $select) {
            if ($select->getAttribute('name') === '') {
                continue;
            }
            $value = '';
            foreach ($xpath->query('.//option', $select) as $option) {
                if ($option->hasAttribute('selected')) {
                    $value = $option->getAttribute('value');
                    break;
                }
            }
            $payload[$select->getAttribute('name')] = $value;
        }

        return $payload;
    }

    public function test_the_free_users_form_opens_and_saves_where_the_levels_column_is_not_there(): void
    {
        $this->signIn();
        $country = (int) (DB::table('countries')->value('id') ?: DB::table('countries')->insertGetId(['name' => 'QA-FULC', 'e_name' => 'QA-FULC', 'created_at' => now(), 'updated_at' => now()]));
        // a phone of its own: where the phone sign-in is installed it is required on this form (login_phone), and the page posts what it shows
        $user = \App\Models\User::factory()->create(['uid' => (string) random_int(10000000, 99999999), 'type_user' => 0, 'agency_id' => 0, 'country_id' => $country, 'phone' => '+2010' . random_int(10000000, 99999999)]);

        // the control, where the levels feature put the column: the page opens as well. The diamonds field is drawn on neither (owner
        // 11-13, the administrator adds coins only - AdminUserFormsWriteNoDiamondsTest). A database without the column is already the case
        // under test.
        if (\Illuminate\Support\Facades\Schema::hasColumn('users', self::COLUMN)) {
            $html = (string) $this->get("/admin/free-users/{$user->id}/edit")->assertOk()->getContent();
            $this->assertStringContainsString('name="name"', $html, 'the control: the form is drawn where the column is');
            $this->assertStringNotContainsString('laravel-admin-exception-trace', $html, 'the control: the edit page drew an exception');
        }

        try {
            if (\Illuminate\Support\Facades\Schema::hasColumn('users', self::COLUMN)) {
                DB::statement('ALTER TABLE `users` RENAME COLUMN `' . self::COLUMN . '` TO `' . self::AWAY . '`');
            }
            UserColumns::flush();
            $this->assertFalse(UserColumns::has(self::COLUMN), 'the column is still there');

            $html = (string) $this->get("/admin/free-users/{$user->id}/edit")->assertOk()->getContent();
            $this->assertStringNotContainsString('laravel-admin-exception-trace', $html, 'the edit page drew an exception');
            $this->assertStringNotContainsString('name="user_diamond"', $html, 'the diamonds field is drawn with no column to write');

            $payload = $this->payload($html);
            $payload['name'] = 'qa-fulc-renamed-' . $user->id;
            $response = $this->put("/admin/free-users/{$user->id}", $payload + ['_token' => csrf_token(), '_method' => 'PUT']);

            $this->assertSame(302, $response->getStatusCode(), 'the save: ' . substr((string) $response->getContent(), 0, 300));
            $this->assertNull(session('errors'), 'the save was refused: ' . json_encode(session('errors')?->getMessages()));
            $this->assertSame('qa-fulc-renamed-' . $user->id, DB::table('users')->where('id', $user->id)->value('name'), 'the save was not stored');
        } finally {
            $this->putTheColumnBack();
        }
    }
}

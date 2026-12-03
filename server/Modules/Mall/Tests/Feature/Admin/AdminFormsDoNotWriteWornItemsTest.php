<?php

namespace Modules\Mall\Tests\Feature\Admin;

use App\Models\Admin;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * #643: users.dress_1..4 (what a user wears) are written by WearService and nowhere else. The admin user form (report_user) used to carry
 * `$form->number('dress_N')`, a free-hand write of the column that left packs.is_used pointing the other way. It shows the value now
 * (display, never posted), and a posted dress_N changes nothing.
 */
class AdminFormsDoNotWriteWornItemsTest extends TestCase
{
    use ProvisionsAdminRbac;
    use \Modules\Mall\Tests\Support\RequiresFeatures;
    use DatabaseTransactions;

    /** the report_user form is the agencies feature's, and it needs the wallet, the gifts and the profile: without them the test says so and skips */
    protected array $needsFeatures = ['AgencyApp', 'Gifts', 'Profile', 'Wallet'];

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL schema');
        }
    }

    private function operator(): void
    {
        $adminId = DB::table('admin_users')->insertGetId(['email' => 'qa643-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA643', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
        $roleId = $this->adminRoleId('administrator');
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        $permissionId = DB::table('admin_permissions')->insertGetId(['name' => 'All ' . uniqid(), 'slug' => '*-' . uniqid(), 'http_method' => '', 'http_path' => '*', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs(Admin::find($adminId), 'admin');
    }

    /** @return array<string, array{0: string}> */
    public static function forms(): array
    {
        return ['report_user' => ['report_user']];
    }

    /** every named field of the rendered edit form, as a browser would post it */
    private function renderedPayload(string $url): array
    {
        $response = $this->get($url);
        $response->assertOk();
        $dom = new \DOMDocument();
        @$dom->loadHTML($response->getContent());
        $xpath = new \DOMXPath($dom);
        $payload = [];
        foreach ($xpath->query('//form//input') as $input) {
            $name = $input->getAttribute('name');
            $type = strtolower($input->getAttribute('type'));
            if ($name === '' || in_array($name, ['_token', '_method'], true) || in_array($type, ['file', 'submit', 'button'], true)) {
                continue;
            }
            if (in_array($type, ['checkbox', 'radio'], true) && ! $input->hasAttribute('checked')) {
                continue;
            }
            $payload[$name] = $input->getAttribute('value');
        }

        return $payload;
    }

    private function user(): User
    {
        return User::factory()->create(['uid' => (string) random_int(10000000, 99999999), 'type_user' => 0, 'dress_1' => 5, 'dress_2' => 6, 'dress_3' => 7]);
    }

    /** @dataProvider forms */
    public function test_the_edit_form_does_not_offer_the_worn_columns_as_inputs(string $path): void
    {
        $this->operator();
        $user = $this->user();

        $payload = $this->renderedPayload("/admin/{$path}/{$user->id}/edit");

        foreach (['dress_1', 'dress_2', 'dress_3'] as $column) {
            $this->assertArrayNotHasKey($column, $payload, "{$path}: {$column} is still a posted input");
        }
        $this->assertNotEmpty($payload, 'the form rendered no inputs: the probe is blind');
    }

    /** @dataProvider forms */
    public function test_a_posted_dress_value_changes_nothing_while_the_rest_of_the_form_saves(string $path): void
    {
        $this->operator();
        $user = $this->user();
        $payload = $this->renderedPayload("/admin/{$path}/{$user->id}/edit");
        $payload['name'] = 'Renamed by qa643';
        $payload += ['dress_1' => '999', 'dress_2' => '999', 'dress_3' => '999'];
        $payload['dress_1'] = '999';

        $this->withoutExceptionHandling();
        $this->put("/admin/{$path}/{$user->id}", $payload + ['_method' => 'PUT']);

        $row = DB::table('users')->where('id', $user->id)->first();
        $this->assertSame('Renamed by qa643', $row->name, "{$path}: the save did not run, so this proves nothing");
        $this->assertSame([5, 6, 7], [(int) $row->dress_1, (int) $row->dress_2, (int) $row->dress_3], "{$path}: a posted dress_N was written");
    }
}

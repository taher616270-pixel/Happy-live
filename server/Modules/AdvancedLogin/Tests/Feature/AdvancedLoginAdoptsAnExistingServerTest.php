<?php

declare(strict_types=1);

namespace Modules\AdvancedLogin\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * A server whose users already signed up by phone or a social account has no 'advanced_login' switch row (the feature did not
 * exist when it was built): the migration puts the row there OPEN so nothing changes for those users and the owner can see and
 * close it. A server without such users keeps what feature:install makes (a CLOSED row, or none yet); a row that exists is
 * never touched.
 */
final class AdvancedLoginAdoptsAnExistingServerTest extends TestCase
{
    use DatabaseTransactions;

    private const FILE = 'AdvancedLogin/Database/Migrations/2026_10_19_100000_open_the_advanced_login_switch_row.php';

    private function migration(): object
    {
        return require base_path('Modules/' . self::FILE);
    }

    /** a server with no phone or social sign-ups and no switch row */
    private function emptyServer(): void
    {
        DB::table('users')->update(['phone' => null, 'google_id' => null, 'huawei_id' => null, 'apple_id' => null]);
        DB::table('app_features')->where('slug', 'advanced_login')->delete();
    }

    private function signedUpWith(array $identity): void
    {
        User::forceCreate(array_merge([
            'name' => 'QA adopt',
            'uid' => 'qa-adopt-' . bin2hex(random_bytes(4)),
            'password' => 'Correct-Horse-1',
            'status' => 1,
        ], $identity));
    }

    private function row(): ?object
    {
        return DB::table('app_features')->where('slug', 'advanced_login')->first();
    }

    /** @return array<string, array{0: array<string, string>}> */
    public static function identities(): array
    {
        return [
            'phone' => [['phone' => '+201000000001']],
            'google' => [['google_id' => 'g-qa-adopt-1']],
            'huawei' => [['huawei_id' => 'h-qa-adopt-1']],
            'apple' => [['apple_id' => 'a-qa-adopt-1']],
        ];
    }

    #[DataProvider('identities')]
    public function test_a_server_with_users_who_signed_up_that_way_gets_the_row_open(array $identity): void
    {
        $this->emptyServer();
        $this->signedUpWith($identity);

        $this->migration()->up();

        $row = $this->row();
        $this->assertNotNull($row, 'the row is there');
        $this->assertSame(1, (int) $row->status, 'and open: nothing changes for those users');
    }

    public function test_a_server_with_email_only_users_gets_no_row(): void
    {
        $this->emptyServer();
        $this->signedUpWith(['email' => 'qa.adopt.' . bin2hex(random_bytes(3)) . '@example.test']);

        $this->migration()->up();

        $this->assertNull($this->row(), 'feature:install makes the row (closed) on such a server');
    }

    public function test_a_blank_phone_is_not_a_sign_up(): void
    {
        $this->emptyServer();
        $this->signedUpWith(['phone' => '']);

        $this->migration()->up();

        $this->assertNull($this->row());
    }

    public function test_a_row_that_exists_is_never_touched_and_running_twice_changes_nothing(): void
    {
        $this->emptyServer();
        $this->signedUpWith(['phone' => '+201000000002']);
        DB::table('app_features')->insert(['name' => 'closed by the owner', 'slug' => 'advanced_login', 'status' => 0, 'created_at' => now(), 'updated_at' => now()]);

        $migration = $this->migration();
        $migration->up();
        $migration->up();

        $this->assertSame(1, DB::table('app_features')->where('slug', 'advanced_login')->count());
        $this->assertSame(0, (int) $this->row()->status, 'closed stays closed');
        $this->assertSame('closed by the owner', $this->row()->name);
    }
}

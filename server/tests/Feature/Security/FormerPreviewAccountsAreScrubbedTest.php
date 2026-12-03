<?php

namespace Tests\Feature\Security;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The preview accounts kept as rows when admin_users.is_preview was dropped must not stay a way in: unusable password, no
 * remember-me token, no session, no e-mail (and ADMIN_EMAIL never stays on one of them). Rows of real staff are untouched.
 *
 * The backup table is created here (DDL commits), so this test cleans up after itself instead of relying on a transaction.
 */
class FormerPreviewAccountsAreScrubbedTest extends TestCase
{
    private const BACKUP = 'admin_users_is_preview_backup_20261106';

    private bool $madeBackup = false;

    /** @var array<int,int> */
    private array $ids = [];

    private string $initialEmail = '';

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql' || ! Schema::hasTable('admin_users') || ! Schema::hasTable('sessions')) {
            $this->markTestSkipped('needs the MySQL schema');
        }
        if (! Schema::hasTable(self::BACKUP)) {
            DB::statement('CREATE TABLE `' . self::BACKUP . '` (id BIGINT UNSIGNED NOT NULL PRIMARY KEY, backed_up_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP)');
            $this->madeBackup = true;
        } elseif (DB::table(self::BACKUP)->exists()) {
            $this->markTestSkipped('a real backup table is present on this database');
        }
        $this->initialEmail = 'initial-' . uniqid() . '@example.test';
    }

    protected function tearDown(): void
    {
        if ($this->ids !== []) {
            DB::table('sessions')->whereIn('user_id', $this->ids)->delete();
            DB::table('admin_users')->whereIn('id', $this->ids)->delete();
        }
        if ($this->madeBackup) {
            DB::statement('DROP TABLE IF EXISTS `' . self::BACKUP . '`');
        }
        parent::tearDown();
    }

    private function account(array $more = []): int
    {
        return $this->ids[] = (int) DB::table('admin_users')->insertGetId($more + [
            'email' => null, 'password' => Hash::make('known-password-1'), 'name' => 'QA', 'type' => 'employee', 'remember_token' => 'tok',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function migrate(): void
    {
        (require base_path('database/migrations/2026_11_06_000300_scrub_former_preview_accounts.php'))->up();
    }

    public function test_a_former_preview_account_cannot_sign_in_and_keeps_no_session(): void
    {
        $preview = $this->account(['email' => 'preview-' . uniqid() . '@example.test']);
        $real = $this->account(['email' => 'real-' . uniqid() . '@example.test']);
        DB::table(self::BACKUP)->insert(['id' => $preview]);
        DB::table('sessions')->insert(['id' => 'qa-' . uniqid(), 'user_id' => $preview, 'payload' => '', 'last_activity' => time()]);
        $realHash = DB::table('admin_users')->where('id', $real)->value('password');

        $this->migrate();

        $row = DB::table('admin_users')->where('id', $preview)->first();
        $this->assertFalse(Hash::check('known-password-1', $row->password));
        $this->assertNull($row->remember_token);
        $this->assertNull($row->email);
        $this->assertSame(0, DB::table('sessions')->where('user_id', $preview)->count());
        $this->assertSame($realHash, DB::table('admin_users')->where('id', $real)->value('password'));
        $this->assertSame('tok', DB::table('admin_users')->where('id', $real)->value('remember_token'));
    }

    public function test_the_initial_admin_email_moves_from_a_preview_account_to_a_real_employee(): void
    {
        config(['admin.initial_email' => $this->initialEmail]);
        $preview = $this->account(['email' => $this->initialEmail]);
        $real = $this->account();
        DB::table(self::BACKUP)->insert(['id' => $preview]);

        $this->migrate();

        $this->assertNull(DB::table('admin_users')->where('id', $preview)->value('email'));
        $this->assertSame($this->initialEmail, DB::table('admin_users')->where('id', $real)->value('email'));
    }
}

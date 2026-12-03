<?php

declare(strict_types=1);

namespace Tests\Feature\Migrations;

use App\Services\Auth\EmailCodes;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The schema baseline gave auth_email_codes.expires_at an ON UPDATE CURRENT_TIMESTAMP, so the counted try of a code moved its expiry to "now" and the
 * code died on its first try. The expiry is only what issue() wrote; an update of the row never moves it.
 */
final class EmailCodesExpiryDoesNotMoveOnUpdateTest extends TestCase
{
    private const MIGRATION = 'database/migrations/2026_11_11_000700_auth_email_codes_expires_at_stops_moving_on_update.php';

    /** @var list<string> */
    private array $emails = [];

    protected function tearDown(): void
    {
        if ($this->emails !== []) {
            DB::table('auth_email_codes')->whereIn('email', $this->emails)->delete();
        }
        parent::tearDown();
    }

    private function issued(): int
    {
        $email = 'expiry-' . uniqid() . '@example.test';
        $this->emails[] = $email;
        app(EmailCodes::class)->issue($email, EmailCodes::PURPOSE_RESET);

        return (int) DB::table('auth_email_codes')->where('email', $email)->value('id');
    }

    private function expiry(int $id): string
    {
        return (string) DB::table('auth_email_codes')->where('id', $id)->value('expires_at');
    }

    private function onUpdate(): bool
    {
        $extra = DB::selectOne(
            "SELECT /*+ MAX_EXECUTION_TIME(10000) */ EXTRA AS extra FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'auth_email_codes' AND COLUMN_NAME = 'expires_at'"
        );

        return str_contains(strtolower((string) $extra->extra), 'on update');
    }

    public function test_a_counted_try_does_not_move_the_expiry(): void
    {
        $id = $this->issued();
        // the row was written an hour ago in every column, so a column that follows the clock on update shows
        DB::table('auth_email_codes')->where('id', $id)->update(['expires_at' => now()->addMinutes(10)->subHour()->toDateTimeString()]);
        $before = $this->expiry($id);

        DB::table('auth_email_codes')->where('id', $id)->increment('attempts');

        $this->assertSame($before, $this->expiry($id), 'the counted try moved expires_at');
        $this->assertFalse($this->onUpdate(), 'expires_at still carries ON UPDATE CURRENT_TIMESTAMP');
    }

    public function test_the_migration_takes_the_on_update_off_a_baseline_shaped_column_and_keeps_the_values(): void
    {
        // the shape the baseline gave the column
        DB::statement('ALTER TABLE `auth_email_codes` MODIFY `expires_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP');
        $this->assertTrue($this->onUpdate());

        $id = $this->issued();
        $kept = '2031-05-06 07:08:09';
        DB::table('auth_email_codes')->where('id', $id)->update(['expires_at' => $kept]);

        (require base_path(self::MIGRATION))->up();

        $this->assertFalse($this->onUpdate());
        $this->assertSame($kept, $this->expiry($id), 'a stored expiry changed');
        DB::table('auth_email_codes')->where('id', $id)->increment('attempts');
        $this->assertSame($kept, $this->expiry($id));

        (require base_path(self::MIGRATION))->up();   // a second run has nothing to do
        $this->assertSame($kept, $this->expiry($id));
    }
}

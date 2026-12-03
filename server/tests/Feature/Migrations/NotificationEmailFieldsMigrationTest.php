<?php

declare(strict_types=1);

namespace Tests\Feature\Migrations;

use App\Models\NotificationTemplate;
use App\Services\Notifications\NotificationTemplates;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The migration that gives a notification email its own fields: a row written before it starts with its in-app text (subject and header = the
 * title, message = the body), a text somebody wrote is never overwritten, and running it again changes nothing.
 */
class NotificationEmailFieldsMigrationTest extends TestCase
{
    use \Tests\Concerns\PlantsASupportTypeEvent;

    use DatabaseTransactions;

    private function migration(): object
    {
        return require base_path('database/migrations/2026_11_01_000000_notification_templates_have_email_fields.php');
    }

    public function test_the_columns_exist(): void
    {
        foreach (['email_subject', 'email_header', 'email_logo', 'email_body'] as $column) {
            $this->assertTrue(Schema::hasColumn('notification_templates', $column), $column);
        }
    }

    public function test_a_row_with_no_email_text_gets_the_in_app_text_and_a_written_one_is_kept(): void
    {
        NotificationTemplates::plantBase();
        $this->plantSupportEvents();
        $old = NotificationTemplate::query()->where('key', 'ticket_closed')->firstOrFail();
        $kept = NotificationTemplate::query()->where('key', 'account_welcome')->firstOrFail();
        DB::table('notification_templates')->where('id', $old->id)->update(['email_subject' => null, 'email_header' => null, 'email_body' => null]);
        DB::table('notification_templates')->where('id', $kept->id)->update(['email_subject' => 'Mine', 'email_header' => null, 'email_body' => 'Mine too']);

        $this->migration()->up();

        $old = $old->fresh();
        $this->assertSame([$old->title, $old->title, $old->body], [$old->email_subject, $old->email_header, $old->email_body]);
        $kept = $kept->fresh();
        $this->assertSame(['Mine', $kept->title, 'Mine too'], [$kept->email_subject, $kept->email_header, $kept->email_body]);

        $before = DB::table('notification_templates')->orderBy('id')->get(['id', 'email_subject', 'email_header', 'email_body'])->all();
        $this->migration()->up();
        $this->assertEquals($before, DB::table('notification_templates')->orderBy('id')->get(['id', 'email_subject', 'email_header', 'email_body'])->all(), 'a second run changes nothing');
    }
}

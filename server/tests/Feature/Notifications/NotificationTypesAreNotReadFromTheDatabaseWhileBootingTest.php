<?php

declare(strict_types=1);

namespace Tests\Feature\Notifications;

use App\Services\Notifications\NotificationTypes;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * php artisan migrate boots the application before it runs a migration, and a provider (Families) asks NotificationTypes::has() while it boots.
 * That used to read notification_templates.email_default, a column the migration of 10-31 adds: on a database older than that migrate died
 * with "Unknown column 'email_default'" before it could add it. While the application boots the types a provider registered are the answer;
 * the rows are read when the first reader asks after the boot.
 */
class NotificationTypesAreNotReadFromTheDatabaseWhileBootingTest extends TestCase
{
    use DatabaseTransactions;

    protected function tearDown(): void
    {
        $this->booted(true);
        NotificationTypes::flush();
        parent::tearDown();
    }

    private function booted(bool $value): void
    {
        $property = new \ReflectionProperty($this->app, 'booted');
        $property->setValue($this->app, $value);
    }

    private function templateRow(): void
    {
        DB::table('notification_templates')->insert(['key' => 'qa.boot_read', 'title' => 't', 'body' => 'b', 'feature_slug' => 'customer_service', 'type_key' => 'qa_boot_read',
            'audience' => 'user', 'channels' => json_encode(['in_app']), 'variables' => json_encode([]), 'enabled' => 1, 'mandatory' => 0, 'editable' => 1,
            'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_a_provider_asking_during_the_boot_does_not_query_the_templates(): void
    {
        $this->templateRow();
        NotificationTypes::flush();
        $this->booted(false);
        $queries = [];
        DB::listen(function ($q) use (&$queries): void {
            $queries[] = $q->sql;
        });

        $this->assertFalse(NotificationTypes::has('qa_boot_read'));
        NotificationTypes::register('qa_provider_type', 'notification_types.qa', 'families');
        $this->assertTrue(NotificationTypes::has('qa_provider_type'));

        $this->assertSame([], array_values(array_filter($queries, fn ($sql) => str_contains($sql, 'notification_templates'))));
    }

    public function test_after_the_boot_the_first_reader_gets_the_types_of_the_rows(): void
    {
        $this->templateRow();
        NotificationTypes::flush();
        $this->booted(false);
        NotificationTypes::has('anything');
        $this->booted(true);

        $this->assertTrue(NotificationTypes::has('qa_boot_read'));
    }
}

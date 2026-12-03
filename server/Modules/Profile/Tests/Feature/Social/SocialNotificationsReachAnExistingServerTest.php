<?php

declare(strict_types=1);

namespace Modules\Profile\Tests\Feature\Social;

use App\Models\NotificationTemplate;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * A server that had the social feature before its notifications were declared (slots.notification_types) gets the rows from
 * feature:upgrade, not from a migration (a migration may not depend on application code). Insert-if-missing: an admin's edit stays.
 */
final class SocialNotificationsReachAnExistingServerTest extends TestCase
{
    use DatabaseTransactions;

    private const KEYS = ['profile.follow', 'profile.visit_profile'];

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir() . '/social-notif-' . bin2hex(random_bytes(4));
        mkdir($this->dir, 0777, true);
        file_put_contents($this->dir . '/modules_statuses.json', json_encode(['Profile' => true]));
        config(['modules.activators.file.statuses-file' => $this->dir . '/modules_statuses.json']);
        if (! DB::table('app_features')->where('slug', 'profile')->exists()) {
            DB::table('app_features')->insert(['slug' => 'profile', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        }
        NotificationTemplate::query()->whereIn('key', self::KEYS)->get()->each->delete();
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir . '/*') ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($this->dir);
        parent::tearDown();
    }

    public function test_the_dry_run_names_the_rows_and_writes_none(): void
    {
        Artisan::call('feature:upgrade', ['feature' => 'profile']);

        $this->assertStringContainsString('would plant  notification profile.follow', Artisan::output());
        $this->assertSame(0, NotificationTemplate::query()->whereIn('key', self::KEYS)->count());
    }

    public function test_upgrade_plants_the_two_templates_and_leaves_an_edited_one_alone(): void
    {
        $this->assertSame(0, Artisan::call('feature:upgrade', ['feature' => 'profile', '--apply' => true]), Artisan::output());

        $rows = NotificationTemplate::query()->whereIn('key', self::KEYS)->get()->keyBy('key');
        $this->assertCount(2, $rows);
        $this->assertSame('profile', $rows['profile.follow']->feature_slug);

        $rows['profile.follow']->update(['body' => 'edited by the admin']);
        $rows['profile.visit_profile']->delete();
        Artisan::call('feature:upgrade', ['feature' => 'profile', '--apply' => true]);

        $this->assertSame('edited by the admin', NotificationTemplate::query()->where('key', 'profile.follow')->value('body'));
        $this->assertSame(1, NotificationTemplate::query()->where('key', 'profile.visit_profile')->count());
        $this->assertSame(2, NotificationTemplate::query()->whereIn('key', self::KEYS)->count());
        $this->assertSame(0, NotificationTemplate::query()->where('key', 'profile.follow_back')->count(), 'the retired template is not planted again');
    }

    public function test_the_module_has_no_migration_that_plants_them(): void
    {
        foreach (glob(dirname(__DIR__, 3) . '/Database/Migrations/*.php') as $file) {
            $this->assertStringNotContainsString('NotificationTemplates', (string) file_get_contents($file), basename($file));
        }
    }
}

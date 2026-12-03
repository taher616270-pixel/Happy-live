<?php

declare(strict_types=1);

namespace Modules\Profile\Tests\Feature\Social;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Nothing sends the follow-back notification: it is not declared, and the row an existing server has is removed after a copy. */
final class FollowBackNotificationIsRetiredTest extends TestCase
{
    use DatabaseTransactions;

    public function test_it_is_not_declared_by_the_feature(): void
    {
        $manifest = json_decode((string) file_get_contents(dirname(__DIR__, 3) . '/feature.json'), true, 512, JSON_THROW_ON_ERROR);
        $keys = array_column($manifest['slots']['notification_types'], 'key');

        $this->assertNotContains('profile.follow_back', $keys);
        $this->assertContains('profile.follow', $keys);
        $this->assertFalse(method_exists(\Modules\Profile\Social\Services\SocialNotifier::class, 'followBack'));
    }

    public function test_the_migration_copies_the_row_then_deletes_only_it(): void
    {
        $base = ['audience' => 'user', 'channels' => 'in_app', 'feature_slug' => 'profile', 'title' => 'admin title', 'body' => 'admin body'];
        DB::table('notification_templates')->whereIn('key', ['profile.follow_back', 'profile.follow'])->delete();
        DB::table('f_profile__follow_back_template_backup')->where('key', 'profile.follow_back')->delete();
        DB::table('notification_templates')->insert($base + ['key' => 'profile.follow_back']);
        DB::table('notification_templates')->insert($base + ['key' => 'profile.follow']);

        $migration = require base_path('Modules/Profile/Database/Migrations/2026_11_03_130000_remove_the_follow_back_notification.php');
        $migration->up();
        $migration->up();

        $this->assertSame(0, DB::table('notification_templates')->where('key', 'profile.follow_back')->count());
        $this->assertSame(1, DB::table('notification_templates')->where('key', 'profile.follow')->count(), 'the other templates stay');
        $this->assertSame('admin body', DB::table('f_profile__follow_back_template_backup')->where('key', 'profile.follow_back')->value('body'), 'the copy keeps the admin text');
    }
}

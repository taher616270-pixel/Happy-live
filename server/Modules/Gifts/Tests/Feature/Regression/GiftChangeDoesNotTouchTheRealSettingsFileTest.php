<?php

namespace Modules\Gifts\Tests\Feature\Regression;

use Tests\Feature\Regression\RegressionTestCase;

use Modules\Gifts\Entities\Gift;

/**
 * backend issue #55.
 *
 * GiftObserver stamps gifts_update_at through settings()->set() whenever an
 * enabled gift is created or deleted, or a gift's enable/show_img changes. That
 * is the app's cache-bust signal and it is right in production. Under test it
 * wrote the developer's real storage/app/settings.json - the one file no
 * DatabaseTransactions rollback, no separate process and no per-database lock
 * undoes - so every test that touches a gift mutated the machine's settings,
 * and on a fresh clone CREATED that file, which switches off the legacy
 * public/settings.json fallback for every run after it.
 *
 * Measured before the fix: GiftTypeMatchesItsCategoryTest alone moved
 * gifts_update_at in storage/app/settings.json from 1789580391 to 1789581362.
 *
 * The bootstraps now point the settings store at a per-database file, the same
 * way they already separate the file cache, compiled views and fake disks.
 */
class GiftChangeDoesNotTouchTheRealSettingsFileTest extends RegressionTestCase
{
    public function test_a_gift_change_stamps_the_test_settings_store_and_leaves_the_real_file_alone(): void
    {
        $realFile = base_path('storage/app/settings.json');
        $before   = is_file($realFile) ? hash_file('sha256', $realFile) : null;

        $gift = Gift::factory()->create(['enable' => 1]);
        $gift->update(['enable' => 0]);
        $gift->delete();

        $this->assertSame(
            $before,
            is_file($realFile) ? hash_file('sha256', $realFile) : null,
            'a gift change under test must not create or rewrite storage/app/settings.json'
        );

        // Reverse risk: isolating the store must not silence the observer. The
        // stamp still lands - in the store this run owns.
        $this->assertNotSame(realpath($realFile) ?: $realFile, realpath(\App\Classes\AppSetting::dataPath()));
        $this->assertIsInt(settings()->get('gifts_update_at'), 'GiftObserver must still stamp gifts_update_at');
    }
}

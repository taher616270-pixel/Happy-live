<?php

declare(strict_types=1);

namespace Modules\GamesUtd\Tests\Feature;

use App\Models\AdminNotification;
use App\Models\NotificationTemplate;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Modules\GamesUtd\Services\Studio\StudioWallet;
use Modules\GamesUtd\Tests\Support\PlantsGamesNotifications;
use Tests\TestCase;

/** The staff's alert about a studio is an event of the notifications page: the admin writes its text and switches it off. */
final class StudioAlertTextTest extends TestCase
{
    use DatabaseTransactions;
    use PlantsGamesNotifications;

    private function bells(int $after): \Illuminate\Support\Collection
    {
        return AdminNotification::where('id', '>', $after)->where('type', 'games_utd_studio')->get();
    }

    public function test_the_alert_carries_its_reason_in_words_and_follows_the_switch(): void
    {
        $this->plantGamesNotifications();
        $after = (int) AdminNotification::max('id');

        app(StudioWallet::class)->announceBlock(2, StudioWallet::STUDIO_HOUR_BLOCK);

        $bell = $this->bells($after);
        $this->assertCount(1, $bell);
        $this->assertSame(['studio' => 2, 'reason' => 'studio_hour_block'], $bell[0]->data);
        $this->assertContains($bell[0]->message, [
            __('games_utd::studio.alert_studio_hour_block', ['studio' => 2], 'en'),
            __('games_utd::studio.alert_studio_hour_block', ['studio' => 2], 'ar'),
        ]);
        $this->assertStringNotContainsString('{', $bell[0]->title . $bell[0]->message);

        NotificationTemplate::query()->where('key', 'games_utd.admin_studio_alert')->update(['enabled' => false]);
        app(StudioWallet::class)->announceBlock(2, StudioWallet::STUDIO_HOUR_BLOCK);
        $this->assertCount(1, $this->bells($after));
    }
}

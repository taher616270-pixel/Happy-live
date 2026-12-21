<?php

declare(strict_types=1);

namespace Modules\GamesUtd\Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\GamesUtd\Tests\Support\PlaysGames;
use Tests\TestCase;

/** The duplicate orders report turns its pages and says when it failed; the totals box can be asked again. */
final class GameReportPagesTest extends TestCase
{
    use DatabaseTransactions;
    use PlaysGames;

    private const REPORT = '/coin-game-archive-report';

    public function test_every_duplicate_order_is_on_one_of_the_pages(): void
    {
        DB::table('coin_game_users_archive')->delete();
        $user = User::factory()->create();
        $game = $this->game();
        $orders = range(900001, 900053);
        foreach ($orders as $order) {
            $this->archivedRound($user->id, $game, self::LOST, 10, now(), $order);
            $this->archivedRound($user->id, $game, self::WON, 3, now(), $order);
        }
        $this->archivedRound($user->id, $game, self::LOST, 10, now(), 900999);
        $admin = $this->platformAdmin();

        $seen = [];
        foreach ([1 => 50, 2 => 3] as $page => $count) {
            $html = $this->actingAs($admin, 'admin')->get(self::REPORT . '?page=' . $page)->assertOk()->getContent();
            preg_match_all('/>(900\d{3})</', $html, $found);
            $this->assertCount($count, array_unique($found[1]), "page {$page}");
            $seen = array_merge($seen, array_map('intval', $found[1]));
        }

        $this->assertEqualsCanonicalizing($orders, array_values(array_unique($seen)), 'an order with one record is not a duplicate');
    }

    public function test_a_report_that_fails_answers_500_with_a_way_to_try_again(): void
    {
        $admin = $this->platformAdmin();
        $this->refuseStatementsWith('coin_game_users_archive');

        $html = $this->actingAs($admin, 'admin')->get(self::REPORT . '?page=2')->assertStatus(500)->getContent();

        $this->assertStringContainsString(self::REPORT . '?page=2', $html);
        $this->assertStringContainsString(e(__('games::dashboard.try_again')), $html);
        $this->assertStringNotContainsString('refused by the test', $html);
    }

    public function test_the_totals_box_says_it_is_loading_and_offers_a_retry(): void
    {
        $html = view('games::admin.info_boxes_loader', ['target' => 'info-boxes', 'url' => '/admin/coin-game-users/ajax'])->render();

        $this->assertStringContainsString('role="status"', $html);
        $this->assertStringContainsString('data-retry', $html);
        $this->assertStringContainsString(e(__('Failed to load totals')), $html);
    }
}

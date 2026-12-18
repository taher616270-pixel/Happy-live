<?php

declare(strict_types=1);

namespace Tests\Unit\Support;

use App\Contracts\LeaderboardReader;
use App\Support\Leaderboards\LeaderboardBoard;
use App\Support\Leaderboards\Leaderboards;
use Tests\TestCase;

final class LeaderboardsTest extends TestCase
{
    private function feedBoard(string $section = 'gifts_sent', array $periods = ['day', 'week', 'month'], ?int $class = 2, bool $reward = false): LeaderboardBoard
    {
        return LeaderboardBoard::fromFeed($section, 'gifts::board.sent', $periods, 'wealth', null, $class, null, $reward);
    }

    public function test_a_registered_board_is_read_back_with_the_json_keys_the_app_expects(): void
    {
        $boards = new Leaderboards();
        $boards->register('gifts', $this->feedBoard());

        $this->assertSame([
            'boards' => [[
                'section' => 'gifts_sent',
                'title_key' => 'gifts::board.sent',
                'legacy_class' => 2,
                'periods' => ['day', 'week', 'month'],
                'scope' => 'global',
                'member_card' => null,
                'reward' => false,
            ]],
        ], $boards->forApp());
        $this->assertSame(['kind' => 'feed', 'feed' => 'wealth', 'history' => 'wealth'], $boards->find('gifts_sent')->toArray()['source']);
        $this->assertArrayNotHasKey('source', $boards->forApp()['boards'][0]);
        $this->assertSame('gifts', $boards->ownerOf('gifts_sent'));
        $this->assertSame('gifts_sent', $boards->byLegacyClass(2)->section);
    }

    public function test_the_order_is_the_order_of_registration(): void
    {
        $boards = new Leaderboards();
        $boards->register('b', $this->feedBoard('zeta', class: 1));
        $boards->register('a', $this->feedBoard('alpha', class: 3));

        $this->assertSame(['zeta', 'alpha'], array_map(fn (LeaderboardBoard $b) => $b->section, $boards->all()));
    }

    public function test_the_same_owner_registering_the_same_board_twice_is_one_registration(): void
    {
        $boards = new Leaderboards();
        $boards->register('gifts', $this->feedBoard());
        $boards->register('gifts', $this->feedBoard());

        $this->assertCount(1, $boards->all());
    }

    public function test_another_owner_taking_a_section_is_refused_and_the_first_stays(): void
    {
        $boards = new Leaderboards();
        $boards->register('gifts', $this->feedBoard());

        try {
            $boards->register('lucky', $this->feedBoard());
            $this->fail('a second owner took the section');
        } catch (\LogicException $e) {
            $this->assertStringContainsString("already registered by 'gifts'", $e->getMessage());
        }
        $this->assertSame('gifts', $boards->ownerOf('gifts_sent'));
    }

    public function test_the_same_owner_with_another_definition_is_refused(): void
    {
        $boards = new Leaderboards();
        $boards->register('gifts', $this->feedBoard());

        $this->expectException(\LogicException::class);
        $boards->register('gifts', $this->feedBoard(reward: true));
    }

    public function test_one_legacy_class_belongs_to_one_board(): void
    {
        $boards = new Leaderboards();
        $boards->register('gifts', $this->feedBoard('gifts_sent', class: 2));

        $this->expectException(\LogicException::class);
        $boards->register('lucky', $this->feedBoard('lucky_sent', class: 2));
    }

    public function test_a_server_with_nobody_showing_boards_registers_and_reads_without_side_effects(): void
    {
        $shared = $this->app->make(Leaderboards::class);
        $this->assertSame($shared, $this->app->make(Leaderboards::class), 'one list per process');

        $before = $shared->forApp();
        $this->app->make(Leaderboards::class)->register('probe_feature', $this->feedBoard('probe_board', class: null));
        $this->assertCount(count($before['boards']) + 1, $shared->forApp()['boards']);
        $this->assertNull($shared->find('nobody_registered_this'));
        $this->assertNull($shared->readerOf('probe_board'), 'a feed board has no reader');
    }

    public function test_a_reader_board_filtered_by_a_member_is_read_through_its_reader(): void
    {
        $reader = new class implements LeaderboardReader {
            public function top(string $period, int $limit, ?int $memberId = null): array
            {
                return [['member_id' => 7, 'score' => 90], ['member_id' => 9, 'score' => 10]];
            }
        };
        $this->app->instance($reader::class, $reader);

        $boards = new Leaderboards();
        $boards->register('gifts', LeaderboardBoard::reader('supporters', 'gifts::board.supporters', ['day', 'month'], $reader::class, 'receiver', null, null, true));

        $board = $boards->find('supporters');
        $this->assertSame('receiver', $board->scope);
        $this->assertTrue($board->reward);
        $this->assertSame([['member_id' => 7, 'score' => 90], ['member_id' => 9, 'score' => 10]], $boards->readerOf('supporters')->top('day', 10, 55));
    }

    public function test_bad_definitions_are_refused(): void
    {
        $bad = [
            'section upper' => fn () => LeaderboardBoard::fromFeed('Gifts', 'gifts::t', ['day'], 'wealth'),
            'title not a key' => fn () => LeaderboardBoard::fromFeed('gifts_x', 'Gifts sent', ['day'], 'wealth'),
            'no periods' => fn () => LeaderboardBoard::fromFeed('gifts_x', 'gifts::t', [], 'wealth'),
            'unknown period' => fn () => LeaderboardBoard::fromFeed('gifts_x', 'gifts::t', ['decade'], 'wealth'),
            'repeated period' => fn () => LeaderboardBoard::fromFeed('gifts_x', 'gifts::t', ['day', 'day'], 'wealth'),
            'class 7' => fn () => LeaderboardBoard::fromFeed('gifts_x', 'gifts::t', ['day'], 'wealth', null, 7),
            'class 0' => fn () => LeaderboardBoard::fromFeed('gifts_x', 'gifts::t', ['day'], 'wealth', null, 0),
            'feed name bad' => fn () => LeaderboardBoard::fromFeed('gifts_x', 'gifts::t', ['day'], 'Wealth!'),
            'scope bad' => fn () => LeaderboardBoard::reader('gifts_x', 'gifts::t', ['day'], LeaderboardReader::class, 'room'),
            'reader is not a reader' => fn () => LeaderboardBoard::reader('gifts_x', 'gifts::t', ['day'], \stdClass::class),
            'member card bad' => fn () => LeaderboardBoard::fromFeed('gifts_x', 'gifts::t', ['day'], 'wealth', null, null, 'Agency X'),
        ];
        foreach ($bad as $name => $make) {
            try {
                $make();
                $this->fail("accepted: {$name}");
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_the_base_side_names_no_feature_and_has_no_ordering(): void
    {
        $files = [base_path('app/Contracts/LeaderboardReader.php'), ...glob(base_path('app/Support/Leaderboards/*.php'))];
        $this->assertCount(3, $files);
        foreach ($files as $file) {
            $code = (string) file_get_contents($file);
            $this->assertStringNotContainsString('Modules\\', $code, basename($file));
            $this->assertDoesNotMatchRegularExpression('/\b(usort|uasort|arsort|asort|sort|DB::|Redis|Cache::)\b/', $code, basename($file) . ' must hold data only');
        }
    }
}

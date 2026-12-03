<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Support\PanelColors;
use App\Support\PanelPalette;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\IsolatesAppSettingsFile;
use Tests\TestCase;

/**
 * PanelColors::resolved() worked the whole palette out on every call: a few milliseconds for the shipped six, tens of them for a dark card under
 * a light page, and every panel page and every push asks. It is worked out once per six now. The memo is a static, so a long-lived worker (Octane) keeps it
 * from one request to the next: it must never answer colours the panel has moved on from, whether the six changed in this process (a save) or in
 * another worker (a row written behind this one's back). The key is the six themselves, so a changed six is a miss and nothing has to invalidate it.
 */
class PanelColorsResolvedIsRememberedTest extends TestCase
{
    use DatabaseTransactions, IsolatesAppSettingsFile;

    private const A = ['primary' => '#047857', 'secondary' => '#1D4ED8', 'background' => '#F6F8FC', 'card' => '#FFFFFF', 'text' => '#0B1020', 'header' => '#FFFFFF'];
    private const B = ['primary' => '#B0267F', 'secondary' => '#0EA5E9', 'background' => '#FFF6DC', 'card' => '#FFFFFF', 'text' => '#111827', 'header' => '#B0267F'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->backupAppSettingsFiles();
        Cache::flush();
        $this->setMemo([]);
    }

    protected function tearDown(): void
    {
        $this->setMemo([]);
        $this->restoreAppSettingsFiles();
        parent::tearDown();
    }

    /** @return array<string, array<string, array<string, string>>> */
    private function memo(): array
    {
        return (new \ReflectionProperty(PanelColors::class, 'resolved'))->getValue();
    }

    private function setMemo(array $memo): void
    {
        (new \ReflectionProperty(PanelColors::class, 'resolved'))->setValue(null, $memo);
    }

    /** another worker's save: rows written behind this process's back, with nothing of PanelColors touched */
    private function writtenByAnotherWorker(array $six): void
    {
        foreach ($six as $role => $hex) {
            DB::table('settings')->updateOrInsert(['key' => PanelColors::key($role)], ['value' => $hex, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function test_the_palette_of_a_six_is_worked_out_once(): void
    {
        $this->writtenByAnotherWorker(self::A);
        $first = PanelColors::resolved();
        $this->assertSame(PanelPalette::compute(self::A), $first);
        $this->assertCount(1, $this->memo());

        // the memo is what answers the next call: an entry nothing but the memo could hold is answered as it stands
        $this->setMemo([array_key_first($this->memo()) => ['light' => ['primary' => 'FROM THE MEMO'], 'dark' => []]]);

        $this->assertSame('FROM THE MEMO', PanelColors::resolved()['light']['primary'], 'the palette was worked out again for a six it already had');
        $this->assertCount(1, $this->memo());
    }

    public function test_a_six_written_by_another_worker_is_answered_at_once_though_this_one_remembers_the_old_palette(): void
    {
        $this->writtenByAnotherWorker(self::A);
        $before = PanelColors::resolved();
        $this->assertNotEmpty($this->memo());

        $this->writtenByAnotherWorker(self::B);
        $after = PanelColors::resolved();

        $this->assertSame(PanelPalette::compute(self::B), $after, 'the colours the panel moved to');
        $this->assertNotSame($before['light']['primary'], $after['light']['primary']);
        $this->assertNotSame($before['dark']['background'], $after['dark']['background']);

        $this->writtenByAnotherWorker(self::A);
        $this->assertSame($before, PanelColors::resolved(), 'and back again');
    }

    public function test_every_one_of_the_six_is_part_of_the_key(): void
    {
        $this->writtenByAnotherWorker(self::A);
        PanelColors::resolved();

        foreach (PanelColors::roles() as $role) {
            $six = PanelColors::six();
            $six[$role] = '#123456';
            $this->writtenByAnotherWorker($six);

            $this->assertSame(PanelPalette::compute($six), PanelColors::resolved(), "only the $role colour changed, and the palette is that of the six before it");
        }
    }

    public function test_a_save_in_this_process_is_answered_at_once_and_so_is_back_to_default(): void
    {
        $this->assertSame([], PanelColors::save(self::A));
        $before = PanelColors::resolved();

        $this->assertSame([], PanelColors::save(['primary' => '#B0267F']));
        $this->assertSame('#B0267F', PanelColors::resolved()['light']['primary'], 'the save moved the six, the memo is of the old six');
        $this->assertNotSame($before['dark']['primary'], PanelColors::resolved()['dark']['primary']);

        PanelColors::reset();
        $this->assertSame(PanelPalette::compute(PanelColors::defaults()), PanelColors::resolved());
    }

    public function test_a_blank_row_falls_back_to_that_colours_default_and_the_memo_follows_it(): void
    {
        $this->writtenByAnotherWorker(self::B);
        $custom = PanelColors::resolved();

        DB::table('settings')->where('key', PanelColors::key('primary'))->update(['value' => '']);

        $this->assertSame(PanelColors::defaults()['primary'], PanelColors::resolved()['light']['primary'], 'the six judged afresh');
        $this->assertNotSame($custom['light']['primary'], PanelColors::resolved()['light']['primary']);
    }

    public function test_the_memory_is_bounded(): void
    {
        $limit = (new \ReflectionClassConstant(PanelColors::class, 'MEMO_SIZE'))->getValue();
        $seen = 0;
        for ($n = 0; $n < $limit * 3; $n++) {
            $this->writtenByAnotherWorker(['primary' => sprintf('#%02X%02X%02X', 10 + $n, 90, 120)] + self::A);
            $this->assertSame(PanelPalette::compute(PanelColors::six()), PanelColors::resolved(), "six number $n");
            $seen = max($seen, count($this->memo()));
        }

        $this->assertGreaterThan(1, $seen, 'the earlier sixes are kept for a while');
        $this->assertLessThanOrEqual($limit, $seen, 'a worker that lives for weeks does not keep every six it ever saw');
    }
}

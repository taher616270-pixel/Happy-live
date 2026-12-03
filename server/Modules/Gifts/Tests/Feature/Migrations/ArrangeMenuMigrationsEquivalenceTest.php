<?php

namespace Modules\Gifts\Tests\Feature\Migrations;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Gifts\Support\GiftsMenuLayout;
use Tests\TestCase;

/**
 * The two arrange-the-menu migrations (gifts, lucky gifts) carry the layout rule inline instead of calling GiftsMenuLayout::arrange().
 * Proof of the same result: each case seeds admin_menu the same way, runs the class, reads the menu, wipes and seeds again, runs the
 * migration, reads it again. The two readings (parents and orders as uri/title, no ids or timestamps) must be equal.
 */
class ArrangeMenuMigrationsEquivalenceTest extends TestCase
{
    use DatabaseTransactions;

    private const MIGRATIONS = [
        'Gifts/Database/Migrations/2026_11_08_000100_arrange_the_gifts_menu_section.php',
        'LuckyGifts/Database/Migrations/2026_11_08_000100_arrange_the_lucky_gifts_menu_pages.php',
    ];

    /** @return array<string, array{0: array}> */
    public static function cases(): array
    {
        $leaf = fn ($parent, string $title, string $uri, int $order, int $arranged = 0) => compact('parent', 'title', 'uri', 'order', 'arranged');

        return [
            'installer order with two strays' => [[
                'section' => ['order' => 900, 'arranged' => 0],
                'rows' => [
                    $leaf('S', 'Gifts', 'gifts', 1), $leaf('S', 'Gift Categories', 'gift-categories', 2), $leaf('S', 'Gift Settings', 'gift-settings', 3),
                    $leaf('S', 'Gift Summary', 'gift-summary', 4), $leaf(0, 'Lucky Gifts Reports', 'lucky-gift-reports', 901), $leaf('S', 'Lucky Gift Settings', 'lucky-gift-settings', 5),
                ],
            ]],
            'section arranged by hand' => [[
                'section' => ['order' => 900, 'arranged' => 1],
                'rows' => [$leaf('S', 'Gift Settings', 'gift-settings', 1), $leaf('S', 'Gifts', 'gifts', 2), $leaf(0, 'Lucky Gifts Reports', 'lucky-gift-reports', 901)],
            ]],
            'a child arranged by hand' => [[
                'section' => ['order' => 900, 'arranged' => 0],
                'rows' => [$leaf('S', 'Gift Settings', 'gift-settings', 1, 1), $leaf('S', 'Gifts', 'gifts', 2), $leaf(0, 'Lucky Gifts Reports', 'lucky-gift-reports', 901)],
            ]],
            'no section, strays only' => [[
                'section' => null,
                'rows' => [$leaf(0, 'Gift Settings', 'gift-settings', 40), $leaf(0, 'Lucky Gifts Reports', 'lucky-gift-reports', 30), $leaf(0, 'Gifts', 'gifts', 50)],
            ]],
            'extra child between the lucky pages and the settings' => [[
                'section' => ['order' => 900, 'arranged' => 0],
                'rows' => [
                    $leaf('S', 'Gift Settings', 'gift-settings', 1), $leaf('S', 'Other page', 'other-gift-page', 2), $leaf('S', 'Gifts', 'gifts', 3),
                    $leaf('S', 'Another', 'another-gift-page', 4), $leaf('S', 'Lucky Gift Settings', 'lucky-gift-settings', 5), $leaf('S', 'Lucky Gifts Reports', 'lucky-gift-reports', 6),
                ],
            ]],
            'already in order' => [[
                'section' => ['order' => 900, 'arranged' => 0],
                'rows' => [
                    $leaf('S', 'Gifts', 'gifts', 1), $leaf('S', 'Gift Categories', 'gift-categories', 2), $leaf('S', 'Gift Summary', 'gift-summary', 3),
                    $leaf('S', 'Lucky Gifts Reports', 'lucky-gift-reports', 4), $leaf('S', 'Lucky Gift Settings', 'lucky-gift-settings', 5), $leaf('S', 'Gift Settings', 'gift-settings', 6),
                ],
            ]],
            'no gifts rows at all' => [['section' => ['order' => 900, 'arranged' => 0], 'rows' => []]],
        ];
    }

    /** @dataProvider cases */
    public function test_the_inline_migration_gives_the_rows_the_class_gives(array $case): void
    {
        if (! Schema::hasColumn('admin_menu', 'arranged')) {
            $this->markTestSkipped('this server has no admin_menu.arranged');
        }
        foreach (self::MIGRATIONS as $file) {
            $this->wipe();
            $this->plant($case);
            $changed = GiftsMenuLayout::arrange();
            $expected = $this->read();

            $this->wipe();
            $this->plant($case);
            $migration = require base_path('Modules/' . $file);
            $migration->up();

            $this->assertSame($expected, $this->read(), $file);
            $this->assertSame(0, GiftsMenuLayout::arrange(), 'the migration left nothing for the class to change ' . $file . ' (class changed ' . $changed . ' the first time)');
        }
    }

    private function wipe(): void
    {
        DB::table('admin_menu')->whereIn('uri', GiftsMenuLayout::ORDER)->delete();
        DB::table('admin_menu')->whereIn('uri', ['other-gift-page', 'another-gift-page'])->delete();
        DB::table('admin_menu')->where('parent_id', 0)->where('title', 'Gifts')->whereNull('uri')->delete();
    }

    private function plant(array $case): void
    {
        $now = now();
        $section = null;
        if ($case['section'] !== null) {
            $section = DB::table('admin_menu')->insertGetId([
                'parent_id' => 0, 'order' => $case['section']['order'], 'title' => 'Gifts', 'icon' => 'fa-gift', 'uri' => null,
                'arranged' => $case['section']['arranged'], 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
        foreach ($case['rows'] as $r) {
            DB::table('admin_menu')->insert([
                'parent_id' => $r['parent'] === 'S' ? $section : $r['parent'], 'order' => $r['order'], 'title' => $r['title'], 'icon' => 'fa-gift',
                'uri' => $r['uri'], 'arranged' => $r['arranged'], 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }

    /** @return list<array<string, mixed>> */
    private function read(): array
    {
        $rows = DB::table('admin_menu as m')->leftJoin('admin_menu as p', 'p.id', '=', 'm.parent_id')
            ->where(fn ($q) => $q->whereIn('m.uri', [...GiftsMenuLayout::ORDER, 'other-gift-page', 'another-gift-page'])->orWhere(fn ($s) => $s->where('m.parent_id', 0)->where('m.title', 'Gifts')->whereNull('m.uri')))
            ->orderBy('m.title')->orderBy('m.uri')
            ->get(['m.title', 'm.uri', 'm.icon', 'm.order', 'm.arranged', 'm.permission', 'p.title as parent_title', 'p.uri as parent_uri', 'm.parent_id']);

        return $rows->map(fn ($r) => [
            'title' => $r->title, 'uri' => $r->uri, 'icon' => $r->icon, 'order' => (int) $r->order, 'arranged' => (int) $r->arranged,
            'permission' => $r->permission, 'parent' => $r->parent_id == 0 ? 'top' : $r->parent_title . '|' . $r->parent_uri,
        ])->all();
    }
}

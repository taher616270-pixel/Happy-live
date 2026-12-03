<?php

namespace Modules\Emoji\Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Emoji\Database\Seeders\EmojiCatalogSeeder;
use Modules\Emoji\Database\UpgradeTasks\ClearTheUntouchedSeedEmojis;
use Tests\TestCase;

/**
 * Owner 2026-11-10: no 631 emojis whose pictures were never anywhere: a fresh install gets one default category and two examples (their
 * pictures ship inside the feature), and an install that got the old seed loses only the rows nobody touched, after a copy.
 *
 * The DDL of the backup tables commits, so the tables are made once by the migration and only rows are inserted here (rolled back, rows of the
 * copies are cleaned by hand).
 */
class EmojiSeedAndCleanupTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
    }

    protected function tearDown(): void
    {
        DB::table('f_emoji__emojis_seed_backup')->whereIn('id', [900001, 900002, 900003, 900004])->delete();
        DB::table('f_emoji__emoji_categories_seed_backup')->whereIn('id', [5, 6, 900010])->delete();
        parent::tearDown();
    }

    /** @return array<string, mixed> */
    private function seedRow(string $file, int $index): array
    {
        $rows = json_decode((string) file_get_contents(base_path('Modules/Emoji/Database/Seeders/data/' . $file)), true);

        return $rows[$index];
    }

    public function test_a_fresh_install_gets_one_default_category_and_two_examples_with_their_pictures(): void
    {
        DB::table('emojis')->delete();
        DB::table('emoji_categories')->delete();

        (new EmojiCatalogSeeder)->run();
        (new EmojiCatalogSeeder)->run();

        $this->assertSame(1, DB::table('emoji_categories')->count());
        $this->assertSame('default', DB::table('emoji_categories')->value('type'));
        $this->assertSame(['files/emojis/default/emoji_laugh.png', 'files/emojis/default/emoji_smile.png'], DB::table('emojis')->orderBy('emoji')->pluck('emoji')->all(), 'two rows, and the second run added none');
        Storage::disk('public')->assertExists('files/emojis/default/emoji_smile.png');
        Storage::disk('public')->assertExists('files/emojis/default/emoji_laugh.png');
        $this->assertSame(128, getimagesizefromstring(Storage::disk('public')->get('files/emojis/default/emoji_smile.png'))[0]);
    }

    public function test_no_install_or_upgrade_runs_the_cleanup_so_a_server_keeps_its_default_emojis(): void
    {
        $manifest = json_decode((string) file_get_contents(dirname(__DIR__, 2) . '/feature.json'), true);

        $this->assertSame([], (array) ($manifest['slots']['data']['upgrade_tasks'] ?? []), 'owner 2026-11-13: Meow keeps its 629 emojis; the clean-up is not an upgrade task');
    }

    public function test_the_task_removes_only_the_seed_rows_nobody_touched_and_keeps_a_copy(): void
    {
        DB::table('emojis')->delete();
        DB::table('emoji_categories')->delete();
        $cat = $this->seedRow('cats.json', 0);   // id 5
        $cat2 = $this->seedRow('cats.json', 1);  // id 6, an admin put an emoji of his own in it
        DB::table('emoji_categories')->insert([$cat, $cat2]);
        $untouched = $this->seedRow('emojis.json', 0);
        $edited = $this->seedRow('emojis.json', 1);
        $edited['name_en'] = 'Renamed by the admin';
        $untouched['emoji_category_id'] = $cat['id'];
        $edited['emoji_category_id'] = $cat['id'];
        $added = array_merge($untouched, ['id' => 900001, 'name' => 'Admin made', 'name_en' => 'Admin made', 'emoji_category_id' => $cat2['id']]);
        DB::table('emojis')->insert([$untouched, $edited, $added]);

        $removed = (new ClearTheUntouchedSeedEmojis)->run();

        $this->assertSame(1, DB::table('emojis')->where('id', $untouched['id'])->doesntExist() ? 1 : 0, 'the untouched row went');
        $this->assertTrue(DB::table('emojis')->where('id', $edited['id'])->exists(), 'the row the admin renamed stays');
        $this->assertTrue(DB::table('emojis')->where('id', 900001)->exists(), 'the row the admin added stays');
        $this->assertTrue(DB::table('f_emoji__emojis_seed_backup')->where('id', $untouched['id'])->exists(), 'copied first');
        $this->assertTrue(DB::table('emoji_categories')->where('id', $cat['id'])->exists(), 'a category that still holds an emoji stays');
        $this->assertTrue(DB::table('emoji_categories')->where('id', $cat2['id'])->exists(), 'a category with an admin emoji stays');
        $this->assertSame(1, $removed);
        $this->assertSame(0, (new ClearTheUntouchedSeedEmojis)->run(), 'a second run finds nothing');
    }

    /** @return array<string, array{0: string, 1: mixed}> every column of an emoji row the seed fills, and a value the seed did not put there */
    public static function everyEmojiColumn(): array
    {
        return [
            'pid' => ['pid', 77],
            'name' => ['name', 'Renamed'],
            'emoji' => ['emoji', 'files/emojis/other/x.webp'],
            't_length' => ['t_length', 9],
            'enable' => ['enable', 0],
            'sort' => ['sort', 200],
            'name_en' => ['name_en', 'Renamed in English'],
            'emoji_category_id' => ['emoji_category_id', 999999],
            'image_type' => ['image_type', 'png'],
            'addtime' => ['addtime', 1767225600],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('everyEmojiColumn')]
    public function test_an_emoji_row_that_differs_from_the_seed_in_this_one_column_stays(string $column, mixed $value): void
    {
        DB::table('emojis')->delete();
        $row = $this->seedRow('emojis.json', 2);
        $this->assertNotSame($value, $row[$column] ?? null, 'the changed value must differ from the seed');
        $row[$column] = $value;
        if ($column !== 'emoji_category_id') {
            DB::table('emoji_categories')->updateOrInsert(['id' => $row['emoji_category_id']], ['title' => json_encode(['en' => 'qa']), 'type' => 'qa-' . $row['emoji_category_id'], 'sort' => 1, 'created_at' => now(), 'updated_at' => now()]);
        }
        DB::table('emojis')->insert($row);

        $removed = (new ClearTheUntouchedSeedEmojis)->run();

        $this->assertSame(0, $removed, "a row changed in {$column} is the admin's");
        $this->assertTrue(DB::table('emojis')->where('id', $row['id'])->exists());
    }

    public function test_an_emoji_row_that_equals_the_seed_in_every_column_goes(): void
    {
        DB::table('emojis')->delete();
        $row = $this->seedRow('emojis.json', 2);
        DB::table('emoji_categories')->updateOrInsert(['id' => $row['emoji_category_id']], ['title' => json_encode(['en' => 'qa']), 'type' => 'qa-' . $row['emoji_category_id'], 'sort' => 1, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('emojis')->insert($row);

        $this->assertSame(1, (new ClearTheUntouchedSeedEmojis)->run());
        $this->assertFalse(DB::table('emojis')->where('id', $row['id'])->exists());
    }

    public function test_a_seeded_category_changed_in_its_title_or_its_type_stays(): void
    {
        DB::table('emojis')->delete();
        DB::table('emoji_categories')->delete();
        $byTitle = $this->seedRow('cats.json', 0);
        $byType = $this->seedRow('cats.json', 1);
        $byTitle['title'] = json_encode(['en' => 'The admin renamed it', 'ar' => 'غيّره المشرف']);
        $byType['type'] = 'made-by-the-admin';
        DB::table('emoji_categories')->insert([$byTitle, $byType]);

        $this->assertSame(0, (new ClearTheUntouchedSeedEmojis)->run());
        $this->assertSame(2, DB::table('emoji_categories')->whereIn('id', [$byTitle['id'], $byType['id']])->count());
    }

    public function test_a_category_of_type_default_stays_even_when_it_equals_a_seed_row_and_nothing_is_in_it(): void
    {
        // a seed in which one category IS the default one (same id, title, type and order as the row the server has): without the exception it would go
        $dir = sys_get_temp_dir() . '/emoji-seed-' . uniqid();
        mkdir($dir);
        $default = ['id' => 5, 'title' => json_encode(['en' => 'default']), 'type' => 'default', 'sort' => 1, 'created_at' => '2026-08-08 11:32:47', 'updated_at' => '2026-08-08 11:32:47'];
        $plain = ['id' => 6, 'title' => json_encode(['en' => 'Plain']), 'type' => 'plain', 'sort' => 2, 'created_at' => '2026-08-08 11:32:47', 'updated_at' => '2026-08-08 11:32:47'];
        file_put_contents($dir . '/cats.json', json_encode([$default, $plain]));
        file_put_contents($dir . '/emojis.json', json_encode([]));
        DB::table('emojis')->delete();
        DB::table('emoji_categories')->delete();
        DB::table('emoji_categories')->insert([$default, $plain]);

        try {
            $removed = (new ClearTheUntouchedSeedEmojis($dir))->run();
        } finally {
            @unlink($dir . '/cats.json');
            @unlink($dir . '/emojis.json');
            @rmdir($dir);
        }

        $this->assertSame(1, $removed, 'only the plain empty seeded category goes');
        $this->assertTrue(DB::table('emoji_categories')->where('id', 5)->exists(), 'the default category stays: the rooms put an emoji with no category in it');
        $this->assertFalse(DB::table('emoji_categories')->where('id', 6)->exists());
    }

    public function test_a_seeded_category_left_empty_goes_and_the_default_one_never_does(): void
    {
        DB::table('emojis')->delete();
        DB::table('emoji_categories')->delete();
        $cat = $this->seedRow('cats.json', 0);
        DB::table('emoji_categories')->insert($cat);
        $changed = $this->seedRow('cats.json', 1);
        $changed['sort'] = 77;
        DB::table('emoji_categories')->insert($changed);
        DB::table('emoji_categories')->insert(['id' => 900010, 'title' => json_encode(['en' => 'default']), 'type' => 'default', 'sort' => 1, 'created_at' => now(), 'updated_at' => now()]);

        $removed = (new ClearTheUntouchedSeedEmojis)->run();

        $this->assertSame(1, $removed);
        $this->assertFalse(DB::table('emoji_categories')->where('id', $cat['id'])->exists());
        $this->assertTrue(DB::table('f_emoji__emoji_categories_seed_backup')->where('id', $cat['id'])->exists());
        $this->assertTrue(DB::table('emoji_categories')->where('id', $changed['id'])->exists(), 'a category the admin changed stays');
        $this->assertTrue(DB::table('emoji_categories')->where('id', 900010)->exists(), 'the default category stays');
    }
}

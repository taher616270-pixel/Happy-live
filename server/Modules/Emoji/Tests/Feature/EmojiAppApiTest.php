<?php

namespace Modules\Emoji\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * The two emoji routes the app dials: GET api/v2/emojis (the enabled emojis, all or one category's) and GET api/v2/emojis/categories (the
 * categories in their order). A disabled emoji is never listed.
 */
class EmojiAppApiTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
        DB::table('app_features')->updateOrInsert(['slug' => 'emoji'], ['name' => 'Emoji', 'name_ar' => 'الإيموجي', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('emojis')->delete();
        DB::table('emoji_categories')->delete();
        Cache::flush();
        Sanctum::actingAs(User::factory()->create());
    }

    private function category(string $en, int $sort): int
    {
        return DB::table('emoji_categories')->insertGetId(['title' => json_encode(['en' => $en]), 'type' => 'plain', 'sort' => $sort, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function emoji(string $name, int $category, int $enable = 1, int $sort = 1): int
    {
        return DB::table('emojis')->insertGetId([
            'pid' => 0, 'name' => $name, 'emoji' => "files/emoji/{$name}.webp", 't_length' => 3, 'enable' => $enable, 'sort' => $sort, 'addtime' => 0,
            'name_en' => $name, 'emoji_category_id' => $category, 'image_type' => 'webp', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_the_emojis_list_only_the_enabled_ones_and_a_category_narrows_it(): void
    {
        $a = $this->category('A', 1);
        $b = $this->category('B', 2);
        $one = $this->emoji('one', $a, 1, 2);
        $two = $this->emoji('two', $a, 1, 1);
        $this->emoji('off', $a, 0);
        $three = $this->emoji('three', $b);

        $all = collect($this->getJson('/api/v2/emojis')->assertOk()->json('data'))->pluck('id')->all();
        $onlyA = collect($this->getJson("/api/v2/emojis?emoji_category_id={$a}")->assertOk()->json('data'))->pluck('id')->all();

        $this->assertEqualsCanonicalizing([$one, $two, $three], $all);
        $this->assertSame([$two, $one], $onlyA, 'the category list is in the emojis order');
    }

    public function test_the_categories_come_in_their_order(): void
    {
        $late = $this->category('Late', 9);
        $early = $this->category('Early', 1);

        $ids = collect($this->getJson('/api/v2/emojis/categories')->assertOk()->json('data'))->pluck('id')->all();

        $this->assertSame([$early, $late], $ids);
    }
}

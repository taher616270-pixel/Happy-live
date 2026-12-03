<?php

namespace Modules\Chat\Tests\LinkPreview;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Modules\Chat\Support\LinkPreview\BackfillLinkPreviewImage;
use Modules\Chat\Support\LinkPreview\LinkPreviews;
use Modules\Chat\Support\LinkPreview\PreviewImage;
use Modules\Chat\Support\LinkPreview\PurgeLinkPreviewImages;
use Modules\Chat\Tests\Support\OpensChatSwitches;
use Tests\TestCase;

/** The cleaner of card pictures: it finds every orphan however many files there are, never reads the messages table by scan, and keeps what a live message or a young file needs. */
final class PurgeLinkPreviewImagesTest extends TestCase
{
    use DatabaseTransactions;
    use OpensChatSwitches;

    private User $sender;

    private User $peer;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Storage::fake('public');
        config(['filesystems.default' => 'public', 'queue.default' => 'sync']);
        $this->openChatSwitches();
        $this->withoutMiddleware([\App\Http\Middleware\CheckLatestToken::class, \App\Http\Middleware\UpdateLastSeen::class]);
        $this->sender = User::factory()->create();
        $this->peer = User::factory()->create();
        Sanctum::actingAs($this->sender);
    }

    private function path(string $seed): string
    {
        return PreviewImage::FOLDER . '/' . substr(sha1($seed), 0, 2) . '/' . sha1($seed) . '.jpg';
    }

    private function stock(string $seed, int $ageDays): string
    {
        $path = $this->path($seed);
        Storage::disk('public')->put($path, 'x');
        touch(Storage::disk('public')->path($path), time() - $ageDays * 86400);

        return $path;
    }

    /** a stored message whose card points at the picture of [$seed] */
    private function messageWith(string $seed, string $key): int
    {
        $id = (int) $this->withHeader('Idempotency-Key', $key)->postJson('/api/Chat-Message', ['user_id' => $this->peer->id, 'message' => 'words only ' . $key])->json('message.id');
        DB::table('chat_messages')->where('id', $id)->update([
            'link_preview' => json_encode(['url' => 'https://x.example.com/', 'title' => 't', 'image' => $this->path($seed)]),
            'link_preview_image' => sha1($seed),
        ]);

        return $id;
    }

    public function test_it_removes_only_old_pictures_nobody_points_at(): void
    {
        $disk = Storage::disk('public');
        $this->stock('orphan', 3);
        $this->stock('used', 3);
        $this->stock('fresh', 0);
        $this->messageWith('used', 'purge-1');

        (new PurgeLinkPreviewImages())->handle();

        $this->assertFalse($disk->exists($this->path('orphan')), 'an old picture with no message is removed');
        $this->assertTrue($disk->exists($this->path('used')), 'a picture a live message points at stays');
        $this->assertTrue($disk->exists($this->path('fresh')), 'a young picture may still be waiting for its message');
    }

    public function test_a_picture_of_a_card_with_an_empty_column_is_kept_and_the_column_is_filled(): void
    {
        $this->stock('legacy', 5);
        $this->stock('orphan', 5);
        $id = $this->messageWith('legacy', 'purge-legacy');
        DB::table('chat_messages')->where('id', $id)->update(['link_preview_image' => null]);
        Cache::forget(BackfillLinkPreviewImage::DONE_KEY);

        (new PurgeLinkPreviewImages())->handle();

        $this->assertTrue(Storage::disk('public')->exists($this->path('legacy')), 'a live card written before the column existed keeps its picture');
        $this->assertFalse(Storage::disk('public')->exists($this->path('orphan')));
        $this->assertSame(sha1('legacy'), DB::table('chat_messages')->where('id', $id)->value('link_preview_image'));
    }

    public function test_the_migration_fills_the_column_of_old_cards_and_leaves_cards_with_no_picture_alone(): void
    {
        $with = $this->messageWith('m1', 'purge-mig-1');
        $without = $this->messageWith('m2', 'purge-mig-2');
        DB::table('chat_messages')->where('id', $with)->update(['link_preview_image' => null]);
        DB::table('chat_messages')->where('id', $without)->update(['link_preview_image' => null, 'link_preview' => json_encode(['url' => 'https://x.example.com/', 'title' => 't', 'image' => null])]);

        $migration = require base_path('Modules/Chat/Database/Migrations/2026_11_18_000100_backfill_link_preview_image_of_chat_messages.php');
        $migration->up();

        $this->assertSame(sha1('m1'), DB::table('chat_messages')->where('id', $with)->value('link_preview_image'));
        $this->assertNull(DB::table('chat_messages')->where('id', $without)->value('link_preview_image'));
    }

    public function test_the_migration_names_a_picture_as_the_card_does_and_marks_the_pass_with_the_key_the_cleaner_asks(): void
    {
        $id = $this->messageWith('seed', 'purge-mig-parity');
        $migration = require base_path('Modules/Chat/Database/Migrations/2026_11_18_000100_backfill_link_preview_image_of_chat_messages.php');
        $images = [
            $this->path('p1'),
            'https://x.example.com/storage/' . $this->path('p2'),
            PreviewImage::FOLDER . '/ab/' . sha1('p3') . '.png',
            'https://elsewhere.example.com/photo.jpg',
            PreviewImage::FOLDER . '/ab/' . strtoupper(sha1('p4')) . '.jpg',
            PreviewImage::FOLDER . '/ab/' . substr(sha1('p5'), 0, 39) . '.jpg',
            null,
        ];

        foreach ($images as $image) {
            $card = ['url' => 'https://x.example.com/', 'title' => 't', 'image' => $image];
            DB::table('chat_messages')->where('id', $id)->update(['link_preview' => json_encode($card), 'link_preview_image' => null]);
            Cache::forget(BackfillLinkPreviewImage::DONE_KEY);

            $migration->up();

            $this->assertSame(LinkPreviews::imageHash($card), DB::table('chat_messages')->where('id', $id)->value('link_preview_image'), 'the name the card gives for ' . json_encode($image));
            $this->assertTrue(Cache::get(BackfillLinkPreviewImage::DONE_KEY), 'the pass is marked complete under the key the cleaner asks');
        }
    }

    public function test_the_picture_of_a_message_deleted_for_both_sides_is_removed_and_one_deleted_for_one_side_stays(): void
    {
        $this->stock('gone-for-all', 3);
        $this->stock('gone-for-one', 3);
        $a = $this->messageWith('gone-for-all', 'purge-2');
        $b = $this->messageWith('gone-for-one', 'purge-3');
        DB::table('chat_messages')->where('id', $a)->update(['user_1_deleted' => now(), 'user_2_deleted' => now()]);
        DB::table('chat_messages')->where('id', $b)->update(['user_1_deleted' => now()]);

        (new PurgeLinkPreviewImages())->handle();

        $this->assertFalse(Storage::disk('public')->exists($this->path('gone-for-all')));
        $this->assertTrue(Storage::disk('public')->exists($this->path('gone-for-one')), 'the other person still sees that message');
    }

    public function test_more_than_two_thousand_files_never_hide_an_orphan_behind_the_used_ones(): void
    {
        $disk = Storage::disk('public');
        $used = [];
        for ($i = 0; $i < 2100; $i++) {
            $this->stock('used-' . $i, 3);
            $used[] = $i;
        }
        $id = (int) $this->withHeader('Idempotency-Key', 'purge-4')->postJson('/api/Chat-Message', ['user_id' => $this->peer->id, 'message' => 'x'])->json('message.id');
        // every one of the 2100 is pointed at: one message per picture is not needed, the column is what is asked, so the rows are made in one insert
        $template = (array) DB::table('chat_messages')->where('id', $id)->first();
        unset($template['id']);
        $rows = [];
        foreach ($used as $i) {
            $rows[] = array_merge($template, ['client_key' => 'bulk-' . $i, 'server_seq' => null, 'link_preview_image' => sha1('used-' . $i)]);
        }
        foreach (array_chunk($rows, 300) as $chunk) {
            DB::table('chat_messages')->insert($chunk);
        }
        for ($i = 0; $i < 150; $i++) {
            $this->stock('orphan-' . $i, 3);
        }

        (new PurgeLinkPreviewImages())->handle();

        $left = 0;
        for ($i = 0; $i < 150; $i++) {
            $left += $disk->exists($this->path('orphan-' . $i)) ? 1 : 0;
        }
        $this->assertSame(0, $left, 'all 150 orphans were removed in the one run');
        $this->assertTrue($disk->exists($this->path('used-0')) && $disk->exists($this->path('used-2099')), 'and the ones a message uses were not touched');
    }

    public function test_the_run_goes_on_from_where_the_last_one_stopped_when_its_time_runs_out(): void
    {
        $disk = Storage::disk('public');
        for ($i = 0; $i < 60; $i++) {
            $this->stock('o-' . $i, 3);
        }
        $count = fn () => count(array_filter(range(0, 59), fn ($i) => $disk->exists($this->path('o-' . $i))));

        for ($run = 0; $run < 80 && $count() > 0; $run++) {
            (new PurgeLinkPreviewImages(0))->handle();
        }

        $this->assertSame(0, $count(), 'with no time at all a run still sweeps one bucket and remembers the next, so the folder is covered over the runs');
        $this->assertGreaterThan(1, $run, 'it took more than one run: the time limit really cut the first');
    }

    public function test_asking_whether_a_picture_is_used_goes_by_the_index_not_by_a_scan_of_the_messages(): void
    {
        $this->stock('o', 3);
        $queries = [];
        DB::listen(function ($q) use (&$queries) {
            $queries[] = $q->sql;
        });

        (new PurgeLinkPreviewImages())->handle();

        $asked = array_values(array_filter($queries, fn ($sql) => str_contains($sql, 'chat_messages')));
        $this->assertNotEmpty($asked);
        foreach ($asked as $sql) {
            $this->assertStringContainsString('link_preview_image', $sql);
            $this->assertStringNotContainsString('like', strtolower($sql));
        }
    }

    public function test_a_picture_that_is_used_again_after_a_day_is_rewritten_so_its_age_starts_over(): void
    {
        $disk = Storage::disk('public');
        $store = new PreviewImage(new \Modules\Chat\Support\LinkPreview\SafeFetcher());
        $url = 'https://cdn.example.com/p.png';
        $path = PreviewImage::FOLDER . '/' . substr(sha1($url), 0, 2) . '/' . sha1($url) . '.jpg';
        $disk->put($path, 'x');
        touch($disk->path($path), time() - 3 * 86400);

        $this->assertSame($path, $store->store($url));

        $this->assertGreaterThan(time() - 60, $disk->lastModified($path), 'the picture a card used again is young again, so the cleaner leaves it');
    }
}

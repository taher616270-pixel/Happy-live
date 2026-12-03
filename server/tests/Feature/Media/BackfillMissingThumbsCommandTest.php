<?php

namespace Tests\Feature\Media;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * media:backfill-thumbs adds the _thumb.webp of pictures that have none. Dry run by default; --apply writes; it never changes a picture,
 * a row or a thumb that exists.
 */
class BackfillMissingThumbsCommandTest extends TestCase
{
    private const TABLE = 'backfill_thumb_pictures';

    protected function setUp(): void
    {
        parent::setUp();
        // an install whose default disk is the private root: the web disk is 'public'
        config(['filesystems.default' => 'local', 'filesystems.disks.local.url' => null]);
        Storage::fake('local');
        Storage::fake('public');
        Schema::dropIfExists(self::TABLE);
        Schema::create(self::TABLE, function (Blueprint $t) {
            $t->id();
            $t->string('picture')->nullable();
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists(self::TABLE);
        parent::tearDown();
    }

    private function pic(string $kind = 'png', int $size = 400): string
    {
        $im = imagecreatetruecolor($size, $size);
        ob_start();
        match ($kind) {
            'jpg' => imagejpeg($im),
            'webp' => imagewebp($im),
            'gif' => imagegif($im),
            default => imagepng($im),
        };

        return (string) ob_get_clean();
    }

    private function row(string $path, ?string $bytes): void
    {
        DB::table(self::TABLE)->insert(['picture' => $path]);
        if ($bytes !== null) {
            Storage::disk('public')->put($path, $bytes);
        }
    }

    private function run_(array $opts = []): int
    {
        return Artisan::call('media:backfill-thumbs', $opts + ['--table' => self::TABLE, '--column' => 'picture']);
    }

    private function files(): array
    {
        return collect(Storage::disk('public')->allFiles())->sort()->values()->all();
    }

    public function test_a_dry_run_writes_nothing(): void
    {
        $this->row('avatars/a.png', $this->pic());
        $before = $this->files();

        $this->assertSame(0, $this->run_());

        $this->assertSame($before, $this->files());
        $this->assertStringContainsString('would make: 1', Artisan::output());
    }

    public function test_apply_makes_a_150_wide_webp_thumb_for_png_jpg_and_webp_pictures_and_touches_nothing_else(): void
    {
        $this->row('avatars/a.png', $this->pic('png'));
        $this->row('profile/b.jpg', $this->pic('jpg'));
        $this->row('avatars/c.webp', $this->pic('webp'));
        $thumbs = ['avatars/versions/a_thumb.webp', 'profile/versions/b_thumb.webp', 'avatars/versions/c_thumb.webp'];

        $this->assertSame(0, $this->run_(['--apply' => true]));

        foreach ($thumbs as $thumb) {
            $info = getimagesizefromstring(Storage::disk('public')->get($thumb));
            $this->assertSame(IMAGETYPE_WEBP, $info[2], $thumb);
            $this->assertSame(150, $info[0], $thumb);
        }
        $this->assertSame(['avatars/a.png', 'avatars/c.webp', 'profile/b.jpg'], array_values(array_diff($this->files(), $thumbs)), 'the pictures are untouched');
        $this->assertSame(['avatars/a.png', 'avatars/c.webp', 'profile/b.jpg'], DB::table(self::TABLE)->orderBy('picture')->pluck('picture')->all(), 'the rows are untouched');
    }

    public function test_a_thumb_that_exists_is_left_as_it_is(): void
    {
        $this->row('avatars/a.png', $this->pic());
        Storage::disk('public')->put('avatars/versions/a_thumb.webp', 'keep me');

        $this->run_(['--apply' => true]);

        $this->assertSame('keep me', Storage::disk('public')->get('avatars/versions/a_thumb.webp'));
    }

    public function test_gifs_missing_files_and_empty_rows_are_skipped(): void
    {
        $this->row('avatars/g.gif', $this->pic('gif'));
        $this->row('avatars/gone.png', null);
        $this->row('', null);
        DB::table(self::TABLE)->insert(['picture' => null]);

        $this->assertSame(0, $this->run_(['--apply' => true]));

        $this->assertSame(['avatars/g.gif'], $this->files());
    }

    public function test_one_row_with_dots_in_its_path_is_unreadable_and_the_run_goes_on(): void
    {
        $this->row('avatars/../secret.png', null);
        $this->row('avatars/a.png', $this->pic());

        $code = $this->run_(['--apply' => true]);

        $this->assertSame(1, $code, 'the run says one row could not be read');
        $this->assertStringContainsString('could not read: 1', Artisan::output());
        $this->assertTrue(Storage::disk('public')->exists('avatars/versions/a_thumb.webp'), 'the rows after it are done');
    }

    public function test_limit_stops_after_that_many_thumbs(): void
    {
        foreach (['a', 'b', 'c'] as $n) {
            $this->row("avatars/{$n}.png", $this->pic());
        }

        $this->run_(['--apply' => true, '--limit' => 2]);

        $this->assertCount(2, array_filter($this->files(), fn ($f) => str_contains($f, '_thumb.webp')));
    }

    public function test_a_file_that_is_not_a_picture_is_reported_and_writes_nothing(): void
    {
        $this->row('avatars/bad.png', 'not a picture');

        $this->assertSame(1, $this->run_(['--apply' => true]));

        $this->assertSame(['avatars/bad.png'], $this->files());
        $this->assertStringContainsString('could not read: 1', Artisan::output());
    }

    public function test_a_table_or_column_that_is_not_a_plain_existing_name_is_refused(): void
    {
        $this->row('avatars/a.png', $this->pic());

        foreach ([['--table' => 'users; DROP TABLE users'], ['--column' => 'picture` FROM users --'], ['--table' => 'no_such_table_here'], ['--column' => 'no_such_column']] as $bad) {
            $this->assertSame(1, $this->run_($bad + ['--apply' => true]), json_encode($bad));
        }
        $this->assertSame(['avatars/a.png'], $this->files());
        $this->assertTrue(Schema::hasTable('users'));
    }
}

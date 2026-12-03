<?php

namespace Tests\Feature\Console;

use App\Console\Commands\PurgeOrphanUploads;
use App\Services\Media\MediaFileService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * purge:orphan-uploads lists by default and, with --apply, removes only a file that is in a panel upload folder, has a generated name, is
 * older than --days (7 by default) and that no cell of any table names.
 */
class PurgeOrphanUploadsTest extends TestCase
{
    use DatabaseTransactions;

    private $disk;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL schema');
        }
        Cache::lock('purge-orphan-uploads')->forceRelease();
        Storage::fake(MediaFileService::webDisk());
        $this->disk = Storage::disk(MediaFileService::webDisk());
    }

    /** a name the upload code generates (a 32-hex hash) */
    private function hex(string $seed): string
    {
        return md5($seed);
    }

    private function store(string $path, int $ageDays = 30): string
    {
        $this->disk->put($path, 'x');
        touch($this->disk->path($path), time() - $ageDays * 86400);

        return $path;
    }

    private function settingPointsAt(string $value, ?string $key = null): void
    {
        DB::table('settings')->insert(['key' => $key ?? 'purge_test_' . md5($value), 'value' => $value]);
    }

    private function apply(array $options = []): \Illuminate\Testing\PendingCommand
    {
        return $this->artisan('purge:orphan-uploads', ['--apply' => true] + $options);
    }

    public function test_a_dry_run_is_the_default_and_deletes_nothing(): void
    {
        $p = $this->store('images/' . $this->hex('a') . '.png');

        $this->artisan('purge:orphan-uploads')->expectsOutputToContain('orphan ' . $p)->assertSuccessful();
        $this->disk->assertExists($p);
    }

    public function test_a_dry_run_does_not_list_a_file_a_row_points_at(): void
    {
        $kept = $this->store('images/' . $this->hex('listed_kept') . '.png');
        $orphan = $this->store('images/' . $this->hex('listed_orphan') . '.png');
        $this->settingPointsAt($kept);

        $this->artisan('purge:orphan-uploads')->expectsOutputToContain('orphan ' . $orphan)->doesntExpectOutputToContain($kept)->assertSuccessful();
    }

    public function test_a_dry_run_also_stops_when_a_table_cannot_be_read(): void
    {
        $this->store('images/' . $this->hex('dry_stop') . '.png');
        DB::listen(function ($query) {
            if (str_contains($query->sql, 'from `settings`')) {
                throw new \RuntimeException('injected read failure');
            }
        });

        $this->artisan('purge:orphan-uploads')->doesntExpectOutputToContain('orphan images/')->expectsOutputToContain('Stopped')->assertFailed();
    }

    public function test_apply_removes_the_old_unreferenced_generated_file_and_keeps_everything_else(): void
    {
        $orphan = $this->store('images/' . $this->hex('orphan') . '.png');
        $bySetting = $this->store('images/' . $this->hex('s') . '.png');
        $byJson = $this->store('images/' . $this->hex('j') . '.png');
        $byUrl = $this->store('images/' . $this->hex('u') . '.png');
        $byEncodedQuery = $this->store('images/' . $this->hex('q') . '.png');
        $byUnicodeJson = $this->store('images/' . $this->hex('x') . '.png');
        $noExtension = $this->store('images/avatar_AbCd1234EfGh');
        $young = $this->store('images/' . $this->hex('young') . '.png', 0);
        $humanName = $this->store('images/my holiday photo.png');
        $humanName2 = $this->store('images/photo_of_me.png');
        $outsideFolder = $this->store('misc/' . $this->hex('misc') . '.png');
        $hidden = $this->store('images/.hidden');
        $this->settingPointsAt('images/' . $this->hex('s') . '.png');
        $this->settingPointsAt('{"icon":"images\\/' . $this->hex('j') . '.png","n":1}');
        $this->settingPointsAt('https://cdn.example.com/storage/images/' . $this->hex('u') . '.png?v=3');
        $this->settingPointsAt('https://x/go?u=images%2F' . $this->hex('q') . '.png&t=1');
        $this->settingPointsAt('{"i":"images\\u002f' . $this->hex('x') . '.png"}');
        $this->settingPointsAt('avatar_AbCd1234EfGh');

        $this->apply()->assertSuccessful();

        $this->disk->assertMissing($orphan);
        foreach ([$bySetting, $byJson, $byUrl, $byEncodedQuery, $byUnicodeJson, $noExtension, $young, $humanName, $humanName2, $outsideFolder, $hidden] as $kept) {
            $this->disk->assertExists($kept);
        }
    }

    #[\PHPUnit\Framework\Attributes\Group('needs:Wallet')]
    public function test_the_fixed_names_the_code_reads_are_never_removed_even_old_and_unreferenced(): void
    {
        // the paths the wallet mirrors its coin and diamond pictures to (the command keeps them while the wallet is installed)
        $paths = ['coin.png', 'user_diamond.png', 'custom_image/gold_coin_icon.png', 'images/coin.png'];
        foreach ($paths as $path) {
            $this->store($path, 3);
        }

        $this->apply(['--days' => 1])->assertSuccessful();

        foreach ($paths as $path) {
            $this->disk->assertExists($path);
        }
    }

    public function test_the_row_that_points_at_a_file_is_what_keeps_it_and_dropping_the_row_frees_it(): void
    {
        $p = $this->store('brand-loader/' . $this->hex('b') . '.png');
        $this->settingPointsAt($p);
        $this->apply()->assertSuccessful();
        $this->disk->assertExists($p);

        DB::table('settings')->where('value', $p)->delete();
        $this->apply()->assertSuccessful();
        $this->disk->assertMissing($p);
    }

    public function test_apply_with_dry_run_is_refused(): void
    {
        $p = $this->store('images/' . $this->hex('d') . '.png');
        $this->apply(['--dry-run' => true])->assertFailed();
        $this->disk->assertExists($p);
    }

    public function test_a_file_survives_in_a_varchar_a_json_and_a_table_without_id(): void
    {
        $table = 'zz_purge_probe_' . getmypid();
        Schema::dropIfExists($table);
        Schema::dropIfExists($table . '_noid');
        Schema::create($table, function ($t) {
            $t->id();
            $t->string('avatar')->nullable();
            $t->json('data')->nullable();
        });
        Schema::create($table . '_noid', function ($t) {
            $t->string('pic')->nullable();
        });
        try {
            $byVarchar = $this->store('images/' . $this->hex('vc') . '.png');
            $byJson = $this->store('images/' . $this->hex('js') . '.png');
            $byNoId = $this->store('images/' . $this->hex('ni') . '.png');
            $orphan = $this->store('images/' . $this->hex('or') . '.png');
            DB::table($table)->insert(['avatar' => $byVarchar, 'data' => json_encode(['pic' => ['url' => $byJson]])]);
            DB::table($table . '_noid')->insert(['pic' => $byNoId]);

            $this->apply()->assertSuccessful();

            $this->disk->assertExists($byVarchar);
            $this->disk->assertExists($byJson);
            $this->disk->assertExists($byNoId);
            $this->disk->assertMissing($orphan);
        } finally {
            Schema::dropIfExists($table);
            Schema::dropIfExists($table . '_noid');
        }
    }

    public function test_a_row_deep_in_a_big_table_is_found_batch_after_batch(): void
    {
        $p = $this->store('images/' . $this->hex('deep') . '.png');
        $rows = [];
        for ($i = 0; $i < 2300; $i++) {
            $rows[] = ['key' => 'purge_bulk_' . $i, 'value' => 'nothing ' . $i];
        }
        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('settings')->insert($chunk);
        }
        $this->settingPointsAt($p, 'purge_bulk_zzz_last');

        $this->apply()->assertSuccessful();

        $this->disk->assertExists($p);
    }

    public function test_the_skipped_tables_do_not_keep_a_file(): void
    {
        if (! Schema::hasTable('sessions')) {
            $this->markTestSkipped('no sessions table');
        }
        $p = $this->store('images/' . $this->hex('sess') . '.png');
        DB::table('sessions')->insert(['id' => 'purge_probe_session', 'payload' => 'a:1:{s:1:"f";s:' . strlen($p) . ':"' . $p . '";}', 'last_activity' => time()]);

        $this->apply()->assertSuccessful();

        $this->disk->assertMissing($p);
    }

    public function test_it_stops_and_deletes_nothing_when_a_table_cannot_be_read(): void
    {
        $orphan = $this->store('images/' . $this->hex('stop') . '.png');
        DB::listen(function ($query) {
            if (str_contains($query->sql, 'from `settings`')) {
                throw new \RuntimeException('injected read failure');
            }
        });

        $this->apply()->expectsOutputToContain('Stopped, nothing deleted')->assertFailed();

        $this->disk->assertExists($orphan);
    }

    public function test_only_files_older_than_days_go_and_the_default_is_seven(): void
    {
        $three = $this->store('images/' . $this->hex('d3') . '.png', 3);
        $eight = $this->store('images/' . $this->hex('d8') . '.png', 8);

        $this->apply()->assertSuccessful();
        $this->disk->assertExists($three);
        $this->disk->assertMissing($eight);

        $this->apply(['--days' => 2])->assertSuccessful();
        $this->disk->assertMissing($three);
    }

    public function test_a_days_that_is_not_a_whole_number_of_one_or_more_is_refused(): void
    {
        $p = $this->store('images/' . $this->hex('bad') . '.png');
        foreach (['-1', '0', 'abc', '1.5'] as $days) {
            $this->apply(['--days' => $days])->assertFailed();
        }
        $this->disk->assertExists($p);
    }

    public function test_dir_limits_the_run_and_refuses_a_path_that_is_not_an_upload_folder(): void
    {
        $inImages = $this->store('images/' . $this->hex('i') . '.png');
        $inVip = $this->store('VIP/' . $this->hex('v') . '.png');

        $this->apply(['--dir' => ['images']])->assertSuccessful();
        $this->disk->assertMissing($inImages);
        $this->disk->assertExists($inVip);

        foreach (['../images', '..', '/images', 'images/../VIP', 'avatars', 'custom_image', '.'] as $dir) {
            $this->apply(['--dir' => [$dir]])->expectsOutputToContain('--dir=')->assertFailed();
        }
        $this->disk->assertExists($inVip);
    }

    public function test_a_folder_that_is_a_symbolic_link_is_refused(): void
    {
        $target = sys_get_temp_dir() . '/purge_target_' . getmypid();
        @mkdir($target);
        $file = $target . '/' . $this->hex('l') . '.png';
        file_put_contents($file, 'x');
        touch($file, time() - 30 * 86400);
        $link = $this->disk->path('images');
        @rmdir($link);
        if (! @symlink($target, $link)) {
            @unlink($file);
            @rmdir($target);
            $this->markTestSkipped('this machine cannot create symbolic links');
        }
        try {
            $this->apply(['--dir' => ['images']])->expectsOutputToContain('symbolic link')->assertFailed();
            $this->apply()->expectsOutputToContain('symbolic link')->assertFailed();
            $this->assertFileExists($file);
        } finally {
            @unlink($link);
            @rmdir($link);
            @unlink($file);
            @rmdir($target);
        }
    }

    public function test_two_runs_at_once_are_refused(): void
    {
        $p = $this->store('images/' . $this->hex('lock') . '.png');
        $held = Cache::lock('purge-orphan-uploads', 60);
        $this->assertTrue($held->get());
        try {
            $this->apply()->expectsOutputToContain('in progress')->assertFailed();
            $this->disk->assertExists($p);
        } finally {
            $held->release();
        }
        $this->apply()->assertSuccessful();
        $this->disk->assertMissing($p);
    }

    public function test_a_reference_saved_while_the_run_is_going_keeps_the_file(): void
    {
        $p = $this->store('images/' . $this->hex('race') . '.png');
        $reads = 0;
        DB::listen(function ($query) use (&$reads, $p) {
            if (str_contains($query->sql, 'information_schema.columns') && ++$reads === 2) {
                DB::table('settings')->insert(['key' => 'purge_race', 'value' => $p]);
            }
        });

        $this->apply()->assertSuccessful();

        $this->assertSame(2, $reads, 'the references are read once to find the orphans and once more right before the deletes');
        $this->disk->assertExists($p);
    }

    public function test_the_allow_list_names_no_fixed_name_folder(): void
    {
        foreach (PurgeOrphanUploads::PANEL_FOLDERS as $folder) {
            $this->assertNotSame('', $folder);
            $this->assertStringNotContainsString('..', $folder);
            $this->assertNotContains($folder, ['custom_image', 'i18n-sheets', 'avatars']);
        }
    }
}

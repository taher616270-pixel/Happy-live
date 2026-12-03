<?php

namespace Modules\Moment\Tests\Feature\Regression;

use Tests\Feature\Regression\RegressionTestCase;

use Modules\Moment\Database\Seeders\DeleteOrphanedMomentGalleriesSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * The seeder decides which moment_galleries rows to delete by asking the
 * filesystem whether each image is still there. It used to ask
 * config('filesystems.default') - written when that was GCS, and still
 * documented that way - but the default became 'local' when GCS was removed on
 * 2026-08-27, and 'local' is rooted at storage/app while published media lives
 * in storage/app/public. Every row would have failed the check.
 *
 * So there are two things to hold down: the disk it asks, and what it does when
 * the answer comes back unanimous. A cleanup that would delete nearly the whole
 * table is far more likely to be misconfigured than correct.
 */
class OrphanedMomentGalleriesGuardTest extends RegressionTestCase
{
    private int $momentId = 0;

    private int $probeUserId = 0;

    /**
     * `moment` has an FK onto `users`, so the parent needs a real owner.
     *
     * This used to be DB::table('users')->value('id') ?? 1 -- a fallback that
     * only works on a database that already has users. On the migrate-only
     * suite schema `users` is empty, so it handed the insert id 1, nothing owns
     * id 1, and both cases died on moment_user_id_foreign before reaching a
     * single assertion. Own the row instead of hoping one is lying around; the
     * probe user is removed again in tearDown.
     */
    private function probeUserId(): int
    {
        if ($this->probeUserId === 0) {
            $this->probeUserId = (int) DB::table('users')->insertGetId([
                'name'       => 'orphan-guard-probe-' . uniqid(),
                'uid'       => 'qa' . substr(bin2hex(random_bytes(6)), 0, 10),
                'status'     => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return $this->probeUserId;
    }

    /** moment_galleries has an FK onto `moment`, so the rows need a real parent. */
    private function momentId(): int
    {
        if ($this->momentId === 0) {
            $this->momentId = (int) DB::table('moment')->insertGetId([
                'user_id'     => $this->probeUserId(),
                'description' => 'orphan-guard probe',
                'created_at'  => now(),
                'updated_at'  => now(),
            ]);
        }

        return $this->momentId;
    }

    private function seedRows(array $images): array
    {
        $ids = [];
        foreach ($images as $img) {
            $ids[] = DB::table('moment_galleries')->insertGetId([
                'moment_id'  => $this->momentId(),
                'image'      => $img,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return $ids;
    }

    private function runSeeder(): void
    {
        Artisan::call('db:seed', [
            '--class' => DeleteOrphanedMomentGalleriesSeeder::class,
            '--force' => true,
        ]);
    }

    protected function tearDown(): void
    {
        if ($this->momentId !== 0) {
            DB::table('moment_galleries')->where('moment_id', $this->momentId)->delete();
            DB::table('moment')->where('id', $this->momentId)->delete();
        }
        if ($this->probeUserId !== 0) {
            DB::table('users')->where('id', $this->probeUserId)->delete();
        }
        parent::tearDown();
    }

    public function test_it_refuses_when_almost_everything_looks_orphaned(): void
    {
        // Twelve rows, none of whose files exist. That is what a wrong disk
        // looks like from the inside, and it is indistinguishable from "all the
        // media really is gone" without stepping back and looking at the share.
        $ids = $this->seedRows(array_map(
            fn ($i) => "moments/guard-probe-missing-{$i}.png",
            range(1, 12)
        ));

        $this->runSeeder();

        $this->assertSame(
            12,
            DB::table('moment_galleries')->whereIn('id', $ids)->count(),
            'Every row must survive. A cleanup that would empty the table has almost '
            . 'certainly been pointed at the wrong disk, and deleting on that basis is '
            . 'unrecoverable.'
        );
    }

    public function test_it_deletes_the_genuinely_missing_one_and_leaves_the_rest(): void
    {
        Storage::disk('public')->makeDirectory('moments');

        $present = [];
        for ($i = 1; $i <= 12; $i++) {
            $path = "moments/guard-probe-present-{$i}.png";
            Storage::disk('public')->put($path, 'x');
            $present[] = $path;
        }

        $ids = $this->seedRows(array_merge($present, ['moments/guard-probe-gone.png']));
        $goneId = end($ids);

        $this->runSeeder();

        $this->assertSame(
            0,
            DB::table('moment_galleries')->where('id', $goneId)->count(),
            'The one row whose file is actually absent should be removed.'
        );

        $this->assertSame(
            12,
            DB::table('moment_galleries')->whereIn('id', array_slice($ids, 0, 12))->count(),
            'And the twelve rows whose files are present should not be touched.'
        );

        foreach ($present as $path) {
            Storage::disk('public')->delete($path);
        }
    }

    public function test_it_resolves_the_disk_the_upload_paths_use(): void
    {
        $source = file_get_contents(
            base_path('Modules/Moment/Database/Seeders/DeleteOrphanedMomentGalleriesSeeder.php')
        );

        // Targets the call, not the word: the docblock names the old default on
        // purpose, to explain why it was wrong.
        $this->assertDoesNotMatchRegularExpression(
            "/Storage::disk\(\s*config\(/",
            $source,
            "The seeder must not resolve its disk from the raw default. On a local-disk "
            . "install that is storage/app, one level above where published media actually "
            . "lives, and every row then looks orphaned."
        );

        $this->assertStringContainsString(
            'Common::webDisk()',
            $source,
            'It must resolve the disk the same way every upload path does.'
        );
    }
}

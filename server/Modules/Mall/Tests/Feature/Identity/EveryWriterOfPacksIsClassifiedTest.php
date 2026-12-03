<?php

declare(strict_types=1);

namespace Modules\Mall\Tests\Feature\Identity;

use PHPUnit\Framework\TestCase;
use Tests\Support\IdentityWriteScan;

/**
 * The frame a user wears (and what puts it on or takes it off) is part of his identity, so every place of the code that writes a pack must
 * say how the identity push hears of it. This reads the app and every feature (not their tests, migrations and one-off scripts) and names each file that writes
 * packs: it must be in one of the three lists below, and the list is checked against the file:
 *   CALLS    the file calls IdentityLook itself (a write that goes around the Pack model: a builder delete or update, or the one writer of what is worn)
 *   MODEL    the file writes only through the Pack model, whose observer (PackObserver) tells the push: a builder write naming a column that decides the frame fails here
 *   NOT_A_FRAME  the file writes packs of kinds that are never a frame, or of a user who is gone
 * A new file that writes packs fails until it is put in a list with its reason.
 */
final class EveryWriterOfPacksIsClassifiedTest extends TestCase
{
    private const CALLS = [
        'Modules/Mall/Services/Wear/WearService.php' => 'the one writer of what is worn: wear, unwear, refresh and the switch of a privilege',
        'Modules/Mall/Repositories/PackRepository.php' => 'the sweep of the ended packs (deleteExpirePack, the schedule) is a builder delete',
        'Modules/Mall/Services/EloquentVipBag.php' => 'a subscription takes its items back (builder deletes) or hands them over (builder update of user_id)',
        'Modules/Mall/Services/EloquentPackGrant.php' => 'removing the packs an event gave is a builder delete',
        'Modules/Mall/Providers/MallServiceProvider.php' => 'deleting a product deletes its packs with a builder',
    ];

    private const MODEL = [
        'Modules/Mall/Http/Controllers/web/UserPackController.php' => 'the panel deletes a pack row',
        'Modules/Mall/Services/BagDelivery.php' => 'buying and opening a pack',
        'Modules/Mall/Services/EloquentOwnedWares.php' => 'the owned wares of a user',
        'Modules/Mall/Services/PackSender.php' => 'a pack sent to another user',
        'Modules/Mall/Support/SeatsCard.php' => 'the seats card pack',
        'Modules/Mall/Support/PackDuration.php' => 'the duration of a pack',
    ];

    private const NOT_A_FRAME = [
        'Modules/Mall/Listeners/DeleteUserPacks.php' => 'the user is being deleted: nobody is left to show',
        'Modules/RoomBackgrounds/Services/MoveBackgroundsToTheBag.php' => 'packs of a background (their own type), never a frame',
    ];

    private const WRITE = '/(?:->|::)(?:update|delete|create|insert|insertGetId|forceDelete|restore|save|upsert|updateOrCreate|firstOrCreate|increment|decrement)\(/';
    private const TOUCHES_PACKS = '/\bPack::|Models\\\\Pack\b|table\(\s*[\'"]packs[\'"]|->packs\(\)|from\(\s*[\'"]packs/';

    private static function root(): string
    {
        return dirname(__DIR__, 5);
    }

    /** @return array<string,string> relative path => code, of the files that write packs */
    private static function writers(): array
    {
        $found = [];
        foreach (['app', 'Modules'] as $top) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::root() . '/' . $top, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                $path = str_replace('\\', '/', $file->getPathname());
                $rel = substr($path, strlen(str_replace('\\', '/', self::root())) + 1);
                if ($file->getExtension() !== 'php' || preg_match('#(^|/)(Tests|tests|Database|deploy|vendor|node_modules)/#', $rel) === 1) {
                    continue;
                }
                $code = (string) file_get_contents($path);
                if (preg_match(self::TOUCHES_PACKS, $code) === 1 && preg_match(self::WRITE, $code) === 1) {
                    $found[$rel] = $code;
                }
            }
        }
        ksort($found);

        return $found;
    }

    public function test_every_file_that_writes_packs_is_classified(): void
    {
        $listed = array_merge(array_keys(self::CALLS), array_keys(self::MODEL), array_keys(self::NOT_A_FRAME));
        $unlisted = array_values(array_diff(array_keys(self::writers()), $listed));

        $this->assertSame([], $unlisted, "these files write packs and are in no list (how does the identity push hear of them?):\n" . implode("\n", $unlisted));
    }

    public function test_every_listed_file_still_writes_packs(): void
    {
        $writers = self::writers();
        foreach (array_merge(array_keys(self::CALLS), array_keys(self::MODEL), array_keys(self::NOT_A_FRAME)) as $path) {
            $this->assertArrayHasKey($path, $writers, "{$path} no longer writes packs (or moved): take it off its list");
        }
    }

    public function test_a_file_that_says_it_calls_the_identity_look_does(): void
    {
        $writers = self::writers();
        foreach (self::CALLS as $path => $why) {
            $this->assertStringContainsString('IdentityLook', $writers[$path] ?? '', "{$path} ({$why}) does not tell the identity push");
        }
    }

    public function test_a_file_that_leaves_it_to_the_observer_has_no_builder_write_of_what_decides_the_frame(): void
    {
        $writers = self::writers();
        foreach (array_keys(self::MODEL) as $path) {
            foreach (['is_used', 'expire', 'type', 'user_id', 'target_id', 'deleted_at'] as $column) {
                $bad = IdentityWriteScan::offenders($writers[$path] ?? '', 'packs', $column, ['\bPacks?::'], 'Pack');
                $this->assertSame([], $bad, "{$path} writes packs.{$column} around the model, where the observer does not hear it:\n" . implode("\n", $bad));
            }
        }
    }

    public function test_the_scan_finds_a_new_writer_and_a_builder_write(): void
    {
        $this->assertSame(1, preg_match(self::TOUCHES_PACKS, "DB::table('packs')->where('id', 1)->delete();"));
        $this->assertSame(1, preg_match(self::WRITE, "DB::table('packs')->where('id', 1)->delete();"));
        $this->assertNotSame([], IdentityWriteScan::offenders("Pack::where('user_id', 1)->update(['is_used' => 0]);", 'packs', 'is_used', ['\bPacks?::'], 'Pack'));
        $this->assertSame([], IdentityWriteScan::offenders("\$pack->update(['is_used' => 0]);", 'packs', 'is_used', ['\bPacks?::'], 'Pack'));
    }
}

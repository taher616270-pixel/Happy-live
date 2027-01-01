<?php

declare(strict_types=1);

namespace Modules\Vip\Tests\Feature\Vip;

use App\Models\User;
use Modules\Vip\Services\PrivilegeGate;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Modules/Vip/deploy/oneoff/backfill-privilege-switches.php (#1309): runs as the script is run (a child php process, the database of the testing env),
 * on rows this test COMMITS (the script is another connection) and removes afterwards. Scoped with --users so nothing else in the
 * database matters. The script is the only thing that writes these rows outside the buttons.
 */
final class BackfillPrivilegeSwitchesScriptTest extends TestCase
{
    /** @var list<int> */
    private array $users = [];
    private string $undoFile;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->undoFile = sys_get_temp_dir() . '/ps-backfill-test-' . uniqid() . '.json';
    }

    protected function tearDown(): void
    {
        if ($this->users !== []) {
            DB::table('user_privilege_switches')->whereIn('user_id', $this->users)->delete();
            DB::table('packs')->whereIn('user_id', $this->users)->delete();
            DB::table('users_vips')->whereIn('user_id', $this->users)->delete();
            DB::table('users')->whereIn('id', $this->users)->delete();
        }
        @unlink($this->undoFile);
        parent::tearDown();
    }

    /** a user with one pack of $type ($packOn) under a subscription in the given state */
    private function scenario(string $vip, bool $packOn, int $type = 13, bool $withVip = true): int
    {
        $user = User::factory()->create();
        $this->users[] = $user->id;
        $vipRow = 0;
        if ($withVip) {
            $clock = match ($vip) {
                'started_on' => ['is_used' => 1, 'expire' => time() + 86400 * 5, 'deleted_at' => null],
                'button_off' => ['is_used' => 0, 'expire' => time() + 86400 * 5, 'deleted_at' => null],
                'not_started' => ['is_used' => 1, 'expire' => null, 'deleted_at' => null],
                'deleted' => ['is_used' => 1, 'expire' => time() + 86400 * 5, 'deleted_at' => now()],
            };
            $oVip = (int) (DB::table('o_vips')->value('id') ?: DB::table('o_vips')->insertGetId(['level' => 999, 'name' => 'bf', 'price' => 1, 'expire' => 30, 'img' => 'x', 'created_at' => now(), 'updated_at' => now()]));
            $vipRow = DB::table('users_vips')->insertGetId([
                'user_id' => $user->id, 'vip_id' => $oVip, 'level' => 1, 'type' => 1, 'qty' => 1, 'days' => 7, 'using' => 1,
                'created_at' => now(), 'updated_at' => now(),
            ] + $clock);
        }
        $ware = (int) (DB::table('wares')->value('id') ?: 1);
        DB::table('packs')->insert([
            'user_id' => $user->id, 'type' => $type, 'target_id' => $ware, 'is_used' => $packOn ? 1 : 0, 'using' => 1, 'get_type' => 1, 'num' => 1,
            'expire' => 0, 'vip_user_id' => $vipRow, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $user->id;
    }

    /** @return array{0:int,1:string} */
    private function script(array $args): array
    {
        putenv('APP_ENV=testing');
        $out = [];
        $code = 0;
        exec('"' . PHP_BINARY . '" ' . escapeshellarg(base_path('Modules/Vip/deploy/oneoff/backfill-privilege-switches.php')) . ' ' . implode(' ', array_map('escapeshellarg', $args)) . ' 2>&1', $out, $code);

        return [$code, implode("\n", $out)];
    }

    private function scoped(array ...$extra): array
    {
        return array_merge(['--users=' . implode(',', $this->users)], ...$extra);
    }

    private function fixtures(): array
    {
        return [
            'chose_off' => $this->scenario('started_on', false),
            'left_on' => $this->scenario('started_on', true),
            'button_off' => $this->scenario('button_off', false),
            'not_started' => $this->scenario('not_started', false),
            'deleted_vip' => $this->scenario('deleted', false),
            'legacy_pack' => $this->scenario('started_on', false, 13, withVip: false),
        ];
    }

    private function switches(): array
    {
        return DB::table('user_privilege_switches')->whereIn('user_id', $this->users)->orderBy('user_id')->get(['user_id', 'type', 'is_on'])->map(fn ($r) => [(int) $r->user_id, (int) $r->type, (int) $r->is_on])->all();
    }

    public function test_the_dry_run_plans_only_the_users_own_choice_and_writes_nothing(): void
    {
        $f = $this->fixtures();

        [$code, $out] = $this->script($this->scoped());

        $this->assertSame(0, $code, $out);
        $this->assertStringContainsString('would_change: 1 rows', $out);
        $this->assertStringContainsString('dry run: nothing written', $out);
        $this->assertSame([], $this->switches());
        $this->assertStringContainsString('"user_id":' . $f['not_started'], $out, 'the not-started subscription is listed for a person');
        $this->assertStringNotContainsString('"user_id":' . $f['chose_off'], explode('not started', $out)[1] ?? '', 'and the real choice is not in that list');
    }

    public function test_apply_writes_exactly_the_choice_and_changes_no_answer_of_the_gate(): void
    {
        $f = $this->fixtures();
        $ids = array_values($f);
        $answers = function () use ($ids) {
            $gate = new PrivilegeGate();
            $out = [];
            foreach ($ids as $id) {
                $out[$id] = $gate->hasForId($id, 13);
            }

            return $out;
        };
        $before = $answers();

        [$code, $out] = $this->script($this->scoped(['--apply']));

        $this->assertSame(0, $code, $out);
        $this->assertSame([[$f['chose_off'], 13, 0]], $this->switches(), 'one row: is_on = 0 for the user who switched it off under a live subscription');
        $this->assertSame($before, $answers(), 'has() before = after, for every user of the fixture');
    }

    public function test_a_second_run_changes_nothing(): void
    {
        $this->fixtures();
        $this->script($this->scoped(['--apply']));
        $rows = $this->switches();

        [, $out] = $this->script($this->scoped(['--apply']));

        $this->assertStringContainsString('would_change: 0 rows', $out);
        $this->assertSame($rows, $this->switches());
    }

    public function test_undo_removes_exactly_what_apply_wrote_and_a_wrong_database_is_refused(): void
    {
        $f = $this->fixtures();
        DB::table('user_privilege_switches')->insert(['user_id' => $f['left_on'], 'type' => 13, 'is_on' => 0, 'created_at' => now(), 'updated_at' => now()]);   // a button press, before the script
        putenv('OUT_FILE=' . $this->undoFile);
        [$applyCode, $applyOut] = $this->script($this->scoped(['--apply']));
        putenv('OUT_FILE');
        $this->assertSame(0, $applyCode, $applyOut);
        $this->assertSame(2, count($this->switches()), 'the button press and the script row');
        $this->assertFileExists($this->undoFile);

        // a row the script wrote that the user has since flipped to ON is his choice now: undo must not delete it
        $flipped = null;
        foreach ($this->switches() as [$u, $t, $on]) {
            if ($u !== $f['left_on']) {
                DB::table('user_privilege_switches')->where('user_id', $u)->where('type', $t)->update(['is_on' => 1]);
                $flipped = [$u, $t, 1];
                break;
            }
        }
        $this->assertNotNull($flipped, 'the script wrote at least one other row');

        [$wrongCode] = $this->script(['--undo=' . $this->undoFile, '--db=some_other_database']);
        $this->assertSame(4, $wrongCode, 'refused without the right --db');
        
        [$code, $out] = $this->script(['--undo=' . $this->undoFile, '--db=' . DB::connection()->getDatabaseName()]);
        $this->assertSame(0, $code, $out);
        $this->assertEqualsCanonicalizing([[$f['left_on'], 13, 0], $flipped], $this->switches(), 'only rows still OFF that the script wrote are gone; the button press and a row the user turned ON stay');
    }
}

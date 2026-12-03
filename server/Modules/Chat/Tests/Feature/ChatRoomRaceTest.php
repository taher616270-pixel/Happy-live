<?php

declare(strict_types=1);

namespace Modules\Chat\Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Chat\Entities\ChatRoom;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * Two requests of two people (two processes, two connections) ask for the room of the same pair at the same instant: both must come away with
 * the same room and the table must hold one row. A single connection cannot show this - the second look would already see the first room.
 *
 * Mutation: delete the `catch (UniqueConstraintViolationException)` in ChatRoom::betweenOrCreate and a round ends with one process failing.
 */
final class ChatRoomRaceTest extends TestCase
{
    /** @var list<int> */
    private array $users = [];

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        $this->dir = sys_get_temp_dir() . '/chat_race_' . bin2hex(random_bytes(5));
        mkdir($this->dir);
        file_put_contents($this->dir . '/ask.php', <<<'PHP'
<?php
chdir($argv[1]);
require $argv[1] . '/vendor/autoload.php';
$app = require $argv[1] . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
touch($argv[5]);
$until = microtime(true) + 60;
while (! file_exists($argv[4]) && microtime(true) < $until) {
    usleep(100);
}
echo Modules\Chat\Entities\ChatRoom::betweenOrCreate((int) $argv[2], (int) $argv[3])->id;
PHP);
    }

    protected function tearDown(): void
    {
        DB::table('chat_rooms')->whereIn('user_id', $this->users)->delete();
        User::whereIn('id', $this->users)->delete();
        foreach (glob($this->dir . '/*') ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($this->dir);
        parent::tearDown();
    }

    public function test_two_processes_asking_for_the_same_pair_at_once_get_one_room(): void
    {
        for ($round = 0; $round < 3; $round++) {
            $a = User::factory()->create();
            $b = User::factory()->create();
            $this->users[] = (int) $a->id;
            $this->users[] = (int) $b->id;
            $go = "{$this->dir}/go{$round}";
            $env = ['APP_ENV' => 'testing', 'DB_DATABASE' => (string) config('database.connections.mysql.database')];

            $procs = [];
            foreach ([[$a->id, $b->id], [$b->id, $a->id]] as $i => [$x, $y]) {
                $procs[$i] = new Process([PHP_BINARY, $this->dir . '/ask.php', base_path(), (string) $x, (string) $y, $go, "{$this->dir}/ready{$round}_{$i}"], base_path(), $env);
                $procs[$i]->setTimeout(120);
                $procs[$i]->start();
            }
            $deadline = microtime(true) + 90;
            while ((! file_exists("{$this->dir}/ready{$round}_0") || ! file_exists("{$this->dir}/ready{$round}_1")) && microtime(true) < $deadline) {
                usleep(20_000);
            }
            touch($go);
            foreach ($procs as $p) {
                $p->wait();
            }

            $out = array_map(fn (Process $p) => $p->getExitCode() . ':' . trim($p->getOutput()) . trim($p->getErrorOutput()), $procs);
            $this->assertSame(0, $procs[0]->getExitCode(), "round {$round}: " . implode(' | ', $out));
            $this->assertSame(0, $procs[1]->getExitCode(), "round {$round}: " . implode(' | ', $out));
            $this->assertSame(trim($procs[0]->getOutput()), trim($procs[1]->getOutput()), "round {$round}: both processes got the same room");
            $this->assertSame(1, ChatRoom::where('pair_key', ChatRoom::pairKey((int) $a->id, (int) $b->id))->count());
        }
    }
}

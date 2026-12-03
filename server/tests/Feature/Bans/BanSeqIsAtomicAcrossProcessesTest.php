<?php

namespace Tests\Feature\Bans;

use PHPUnit\Framework\TestCase;

/**
 * a reviewer probe, kept: the ban event number is handed out by queue workers, the web request and the sweep
 * job at once, each a separate PHP process. A collision drops an event on the app (equal or lower is
 * ignored), e.g. a ban_lifted, and leaves the ban screen up. Real processes on a shared file cache; plain
 * PHPUnit, because it must not touch the suite's database or its array cache.
 *
 * The workers write to FILES, not pipes: every worker boots the framework and prints deprecations from
 * unrelated files to stderr, and an unread pipe that fills blocks its writer, which made this test flaky
 * for reasons that had nothing to do with the numbers.
 */
class BanSeqIsAtomicAcrossProcessesTest extends TestCase
{
    public function test_six_processes_never_hand_out_the_same_number_and_each_sees_it_grow(): void
    {
        $dir = sys_get_temp_dir() . '/ban-seq-' . uniqid();
        mkdir($dir, 0777, true);
        $go = $dir . '/go';
        $worker = dirname(__DIR__, 2) . '/Support/ban_seq_worker.php';

        $procs = [];
        for ($w = 0; $w < 6; $w++) {
            $cmd = escapeshellarg(PHP_BINARY) . ' -d memory_limit=512M -d display_errors=0 -d error_reporting=0 '
                . escapeshellarg($worker) . " 40 " . escapeshellarg($go) . " " . escapeshellarg($dir . '/cache') . ' 987654321';
            $procs[$w] = proc_open($cmd, [1 => ['file', "{$dir}/out{$w}", 'w'], 2 => ['file', "{$dir}/err{$w}", 'w']], $pipes);
        }

        // Release them only once every worker has booted: no start time to guess, so no dependence on boot speed.
        $deadline = microtime(true) + 120;
        while (count(glob($go . '.ready.*') ?: []) < 6 && microtime(true) < $deadline) {
            usleep(20000);
        }
        $this->assertCount(6, glob($go . '.ready.*') ?: [], 'workers did not all boot');
        touch($go);

        $all = [];
        foreach ($procs as $w => $proc) {
            $exit = proc_close($proc);
            $out = (string) file_get_contents("{$dir}/out{$w}");
            $err = (string) file_get_contents("{$dir}/err{$w}");

            // The result is the last line made only of digits and commas; anything else is noise.
            $lines = array_values(array_filter(array_map('trim', explode("\n", $out)), fn ($l) => $l !== '' && preg_match('/^[0-9,]+$/', $l)));
            $mine = array_map('intval', array_filter(explode(',', (string) end($lines)), 'strlen'));

            $real = implode(' | ', array_filter(explode("\n", $err), fn ($l) => $l !== '' && ! str_contains($l, 'Deprecated')));
            $this->assertCount(40, $mine, "worker {$w} did not finish (exit {$exit}); stderr: " . substr($real, 0, 600) . ' stdout: ' . substr($out, 0, 200));

            $sorted = $mine;
            sort($sorted);
            $this->assertSame($sorted, $mine, "worker {$w} saw its own numbers go backwards");
            array_push($all, ...$mine);
        }

        $this->assertCount(240, $all);
        $this->assertSame(240, count(array_unique($all)), 'duplicates: ' . (240 - count(array_unique($all))));
    }
}

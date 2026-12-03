<?php

namespace Tests\Browser;

use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

/**
 * The repeater's own script (public/js/panel-kit.js) on the real component, in a real headless Chrome. The "Browser" testsuite:
 * it needs node and Chrome, and it FAILS (never skips) when either is missing. Chrome comes from CHROME_PATH, else the usual places.
 */
class PanelRepeaterBrowserTest extends TestCase
{
    private const FIELDS = "[['key' => 'id', 'type' => 'hidden'], ['key' => 'name', 'type' => 'text', 'label' => 'Field name'], ['key' => 'type', 'type' => 'select', 'label' => 'Kind', 'options' => ['text' => 'Text', 'int' => 'Digits'], 'default' => 'text'], ['key' => 'amount', 'type' => 'number', 'label' => 'Amount']]";

    private const CHROME_DEFAULTS = [
        'C:/Program Files/Google/Chrome/Application/chrome.exe',
        'C:/Program Files (x86)/Google/Chrome/Application/chrome.exe',
        'C:/Program Files/Microsoft/Edge/Application/msedge.exe',
        '/usr/bin/google-chrome',
        '/usr/bin/google-chrome-stable',
        '/usr/bin/chromium',
        '/usr/bin/chromium-browser',
        '/snap/bin/chromium',
        '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',
    ];

    private function chrome(): string
    {
        $fromEnv = getenv('CHROME_PATH');
        if ($fromEnv !== false && $fromEnv !== '') {
            $this->assertFileExists($fromEnv, 'CHROME_PATH points at a file that is not there');

            return $fromEnv;
        }
        foreach (self::CHROME_DEFAULTS as $path) {
            if (is_file($path)) {
                return $path;
            }
        }
        $this->fail('The Browser testsuite needs Chrome: set CHROME_PATH to chrome / chromium (looked in ' . implode(', ', self::CHROME_DEFAULTS) . ')');
    }

    /** @return array{0: string, 1: string, 2: int} stdout, stderr, exit code */
    private function exec(array $command): array
    {
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $this->assertIsResource($process, 'could not start ' . $command[0]);
        $out = stream_get_contents($pipes[1]);
        $err = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return [(string) $out, (string) $err, proc_close($process)];
    }

    public function test_the_script_adds_removes_and_orders_and_the_post_follows_the_screen(): void
    {
        [$node] = $this->exec(['node', '--version']);
        $this->assertStringStartsWith('v', trim($node), 'The Browser testsuite needs node on the PATH');
        $chrome = $this->chrome();

        $file = tempnam(sys_get_temp_dir(), 'rep');
        try {
            file_put_contents($file, Blade::render('<form><x-panel.repeater name="fields" :fields="' . self::FIELDS . '" max="3" /></form>'));
            [$stdout, $stderr, $code] = $this->exec(['node', base_path('tests/js/repeater_behaviour.mjs'), $file, $chrome]);
        } finally {
            @unlink($file);
        }

        $out = json_decode($stdout, true);
        $this->assertSame(0, $code, "the browser run failed.\nstdout: $stdout\nstderr: $stderr");
        $this->assertIsArray($out, "stdout: $stdout\nstderr: $stderr");
        $this->assertArrayNotHasKey('error', $out, $stdout);

        $this->assertSame(['rows' => 1, 'removeDisabled' => true, 'upDisabled' => true, 'downDisabled' => true], $out['start'], 'one row to start with, and the last row cannot be removed');
        $this->assertSame(2, $out['afterAdd']['rows']);
        $this->assertFalse($out['afterAdd']['removeDisabled']);
        $this->assertSame('', $out['afterAdd']['newBlank']);
        $this->assertSame('text', $out['afterAdd']['typeDefault'], 'the new row takes the field defaults');
        $this->assertTrue($out['afterAdd']['focused']);
        $this->assertSame(['firstUp' => true, 'firstDown' => false, 'lastUp' => false, 'lastDown' => true], $out['edges'], 'the arrows that lead nowhere are off');

        $this->assertSame(['fields[0][name]=B', 'fields[1][name]=A'], $out['afterUp'], 'moving a row up renumbers the names to the screen order');
        $this->assertSame(['fields[0][name]=A', 'fields[1][name]=B'], $out['afterDown'], 'the arrow down moves the row after the next one');
        $this->assertSame(['fields[0][name]=A', 'fields[1][name]=B'], $out['afterDisabledDown'], 'a disabled arrow changes nothing');
        $this->assertSame(['fields[0][name]=B', 'fields[1][name]=A', 'fields[2][name]=C'], $out['threeRows']['posted']);
        $this->assertTrue($out['threeRows']['addDisabled'], 'max=3 stops the fourth row');
        $this->assertSame(['fields[0][name]=A', 'fields[1][name]=C'], $out['afterRemove']);
        $this->assertTrue($out['idsUnique']);

        $this->assertSame(['fields[0][name]=A', 'fields[1][name]=C'], $out['dragWithoutHandle']['posted'], 'a drag that did not start on the handle moves nothing');
        $this->assertFalse($out['dragWithoutHandle']['draggable']);
        $this->assertTrue($out['draggableAfterHandle'], 'the handle makes the row draggable');
        $this->assertFalse($out['draggableAfterMouseup'], 'letting go without dragging takes it back');
        $this->assertSame(['fields[0][name]=C', 'fields[1][name]=A'], $out['afterDrag'], 'a dragged row lands where it was dropped');
        $this->assertFalse($out['draggableAfterDrop']);
        $this->assertGreaterThanOrEqual(6, $out['changes'], 'every change tells the form');
    }
}

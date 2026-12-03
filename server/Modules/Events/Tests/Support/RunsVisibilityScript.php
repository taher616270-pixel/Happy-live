<?php

namespace Modules\Events\Tests\Support;

/**
 * Runs the `visibilitychange` listener a page really ships, in node, with a stand-in document: the proof is the class the page's root really gets
 * when the page is hidden and shown again, not that a listener is written in the source.
 */
trait RunsVisibilityScript
{
    /**
     * @param  string  $html   the page
     * @param  array<int, bool>  $hiddenSteps  the value of `document.hidden` at each `visibilitychange`
     * @return array<int, string> the root's class list after each step
     */
    private function rootClassesAfterVisibility(string $html, array $hiddenSteps): array
    {
        $node = trim((string) @shell_exec('node --version 2>&1'));
        if (! str_starts_with($node, 'v')) {
            $this->markTestSkipped('node is not available');
        }
        $this->assertSame(1, preg_match("~document\.addEventListener\('visibilitychange', function \(\) \{.*?\}\);~s", $html, $m), 'the page listens for visibilitychange');
        $driver = <<<'JS'
var handlers = {};
var set = new Set(['ws']);
var document = {
    hidden: false,
    documentElement: { classList: { toggle: function (c, on) { if (on === undefined) { on = !set.has(c); } if (on) set.add(c); else set.delete(c); return on; } } },
    addEventListener: function (n, f) { handlers[n] = f; }
};
JS
            . $m[0] . "\nvar out = [];\nJSON.parse(process.argv[2]).forEach(function (h) { document.hidden = h; handlers.visibilitychange(); out.push(Array.from(set).sort().join(' ')); });\nconsole.log(JSON.stringify(out));";
        $base = tempnam(sys_get_temp_dir(), 'vis');
        $file = $base . '.js';
        file_put_contents($file, $driver);
        try {
            $out = shell_exec('node ' . escapeshellarg($file) . ' ' . escapeshellarg(json_encode($hiddenSteps)) . ' 2>&1');
        } finally {
            @unlink($file);
            @unlink($base);
        }
        $decoded = json_decode((string) $out, true);
        $this->assertIsArray($decoded, 'the script ran: ' . $out);

        return $decoded;
    }
}

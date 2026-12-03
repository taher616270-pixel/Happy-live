<?php

namespace Modules\Live\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * The live panel is drawn with the kit: no controller or view of the feature writes inline styles, hand-made badges or buttons.
 */
class LivePanelBuildsNoHtmlByHandTest extends TestCase
{
    public function test_no_inline_style_and_no_hand_made_badge_or_button(): void
    {
        $bad = [];
        foreach (['Admin', 'Resources/views'] as $dir) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(__DIR__ . '/../../' . $dir));
            foreach ($it as $file) {
                if (! $file->isFile() || ! preg_match('/\.php$/', $file->getFilename())) {
                    continue;
                }
                foreach (file($file->getPathname()) as $i => $line) {
                    if (preg_match('/style=[\x27"]|<span class=[\x27"](label|badge|text-)|class=[\x27"]btn |class=[\x27"]pnl-btn /', $line)) {
                        $bad[] = $file->getFilename() . ':' . ($i + 1);
                    }
                }
            }
        }

        $this->assertSame([], $bad);
    }
}

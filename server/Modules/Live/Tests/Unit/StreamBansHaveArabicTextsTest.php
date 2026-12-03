<?php

namespace Modules\Live\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * The two bans of the live broadcast (StreamBans) carry a label and a help line, and both have Arabic in the feature's texts: the ban form, the
 * ban lists and the messages to a banned person do not show the keys (`enter_streams`, `open_stream`) or an English line.
 */
class StreamBansHaveArabicTextsTest extends TestCase
{
    public function test_each_ban_has_a_label_and_a_help_with_arabic(): void
    {
        $src = (string) file_get_contents(__DIR__ . '/../../Support/StreamBans.php');
        $ar = (array) json_decode((string) file_get_contents(__DIR__ . '/../../Resources/lang/ar.json'), true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame(2, preg_match_all("/BanRestrictions::register\('live', self::\w+, \[([^\]]*)\]\)/", $src, $m));
        foreach ($m[1] as $spec) {
            $this->assertSame(1, preg_match("/'label' => '([^']+)'/", $spec, $label), 'a ban without a label shows its key');
            $this->assertSame(1, preg_match("/'help' => '([^']+)'/", $spec, $help));
            foreach ([$label[1], $help[1]] as $text) {
                $this->assertArrayHasKey($text, $ar, $text);
                $this->assertMatchesRegularExpression('/\p{Arabic}/u', $ar[$text], $text);
            }
        }
    }
}

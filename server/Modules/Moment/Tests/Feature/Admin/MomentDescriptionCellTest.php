<?php

namespace Modules\Moment\Tests\Feature\Admin;

use Modules\Moment\Admin\DescriptionCell;
use Tests\TestCase;

/** The panel lists show the cut description, and a long one opens to the whole text (the admin reads all of what was posted). */
final class MomentDescriptionCellTest extends TestCase
{
    public function test_a_short_description_is_the_cut_text_without_a_fold(): void
    {
        $html = DescriptionCell::html('hello there');

        $this->assertStringContainsString('hello there', $html);
        $this->assertStringNotContainsString('<details', $html);
    }

    public function test_a_long_description_opens_to_the_whole_text_and_is_escaped(): void
    {
        $tail = 'THE-END-OF-A-VERY-LONG-POST';
        $text = str_repeat('word ', 30) . '<script>alert(1)</script> ' . $tail;

        $html = DescriptionCell::html($text);

        $this->assertStringContainsString('<details', $html);
        $this->assertStringContainsString($tail, $html, 'the whole text is in the cell');
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
    }

    public function test_an_empty_description_is_a_dash(): void
    {
        $this->assertStringContainsString('—', DescriptionCell::html(null));
    }
}

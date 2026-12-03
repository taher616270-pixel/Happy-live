<?php

declare(strict_types=1);

namespace Modules\Levels\Tests\Feature;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Levels\Tests\Unit\LanguageFilesHaveNoDoubleEncodedTextTest;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The page of the bulk creation of levels, as the admin sees it: the notice at its top was unreadable letters in Arabic (twenty texts of the feature's panel
 * dictionary had been saved as UTF-8 read as Latin-1), and the notice, the progress bar and the "Create the levels" button were three blocks laid one under the
 * other with nothing between them. They are parts of the one form card now: the card's grid spaces the notice and the progress, its foot holds the button.
 */
final class LevelBulkPageTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private const NOTICE_AR = 'تعديل مستوى يغيّر مستوى كل المستخدمين على هذا السلم، رفعًا أو خفضًا، في الخلفية.';

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('app_features')->updateOrInsert(['slug' => 'levels'], ['name' => 'levels', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        Cache::forget('app_feature_status_levels');
    }

    protected function tearDown(): void
    {
        Cache::forget('app_feature_status_levels');
        parent::tearDown();
    }

    private function admin(): Admin
    {
        $id = DB::table('admin_users')->insertGetId(['email' => 'lbp-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'lbp', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator', ['name' => 'Administrator']), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);

        return Admin::findOrFail($id);
    }

    private function page(string $locale): \DOMDocument
    {
        $this->app['auth']->forgetGuards();
        $html = $this->actingAs($this->admin(), 'admin')->withHeaders(['X-Locale' => $locale])->get('/admin/level-bulk-images')->assertOk()->getContent();

        $dom = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8"?>' . $html);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return $dom;
    }

    /** @return list<\DOMNode> */
    private function find(\DOMDocument $dom, string $xpath): array
    {
        return iterator_to_array((new \DOMXPath($dom))->query($xpath));
    }

    private function has(string $class): string
    {
        return "contains(concat(' ', normalize-space(@class), ' '), ' {$class} ')";
    }

    public function test_the_notice_says_what_an_edit_does_in_arabic_and_no_text_of_the_page_is_double_encoded(): void
    {
        $dom = $this->page('ar');
        $notice = $this->find($dom, "//div[@id='levelBulk']//div[{$this->has('pnl-alert')} and not(@id)]");
        $this->assertCount(1, $notice, 'the page has its notice');
        $this->assertSame(self::NOTICE_AR, trim((string) preg_replace('/\s+/u', ' ', $notice[0]->textContent)));

        $texts = [];
        foreach ($this->find($dom, "//div[@id='levelBulk']//text()[not(ancestor::script)]") as $node) {
            $text = trim((string) $node->nodeValue);
            if ($text !== '' && LanguageFilesHaveNoDoubleEncodedTextTest::isDoubleEncoded($text)) {
                $texts[] = $text;
            }
        }
        $this->assertSame([], $texts, 'a text of the page is UTF-8 read as Latin-1 and encoded again');
    }

    public function test_the_notice_the_progress_and_the_button_are_parts_of_the_one_form_card(): void
    {
        $dom = $this->page('en');
        $card = "//form[@id='levelBulkForm']//div[{$this->has('pnl-card')}]";

        $this->assertCount(1, $this->find($dom, "{$card}//div[{$this->has('pnl-card__body')}]//div[{$this->has('pnl-alert')} and {$this->has('span-2')} and not(@id) and not(@hidden)]"), 'the notice is a full-width line of the card grid');
        $this->assertCount(1, $this->find($dom, "{$card}//div[{$this->has('pnl-card__body')}]//div[@id='bulkProgressWrap' and {$this->has('span-2')}]"), 'the progress is a full-width line of the card grid');
        $this->assertCount(1, $this->find($dom, "{$card}/div[{$this->has('pnl-card__foot')}]//button[@id='bulkStart' and @type='submit']"), 'the button is in the foot of the card');
    }

    public function test_the_progress_is_a_bar_that_shows_and_its_words_and_figure_are_outside_the_kits_clipped_label(): void
    {
        $dom = $this->page('en');
        $wrap = "//div[@id='bulkProgressWrap']";

        // the kit's progress is 8px high with its overflow hidden (the old .pnl-progress rule): with a label of its own the label takes the 8px and the bar is under
        // them, out of sight. So the component is the bar alone, and the words and the figure are the label of the field that holds it.
        $this->assertCount(1, $this->find($dom, "{$wrap}//div[@id='bulkProgress']//div[@role='progressbar']//i"), 'the bar has its fill');
        $this->assertCount(0, $this->find($dom, "{$wrap}//*[{$this->has('pnl-progress__head')}]"), 'no label inside the kit progress');
        $this->assertCount(1, $this->find($dom, "{$wrap}//span[{$this->has('pnl-label')} and @id='bulkProgressLabel']//bdi[@id='bulkProgressFigure']"), 'the words and the figure sit on the label of the field');

        // what the page script writes into must be on the page
        $script = implode("\n", array_map(fn (\DOMNode $node) => $node->textContent, $this->find($dom, "//div[@id='levelBulk']//script")));
        foreach (['#bulkProgress .pnl-progress__bar', 'bulkProgressFigure'] as $target) {
            $this->assertStringContainsString($target, $script, "the script no longer writes into {$target}");
        }
    }

    public function test_nothing_but_the_form_and_the_report_is_laid_on_the_page_itself(): void
    {
        $dom = $this->page('en');

        $blocks = array_map(fn (\DOMNode $node) => $node->getAttribute('id'), $this->find($dom, "//div[@id='levelBulk']/*[not(self::script)]"));

        $this->assertSame(['levelBulkForm', 'bulkReportWrap'], $blocks, 'a notice, a progress bar or a row of buttons laid between them would touch their neighbours');
    }
}

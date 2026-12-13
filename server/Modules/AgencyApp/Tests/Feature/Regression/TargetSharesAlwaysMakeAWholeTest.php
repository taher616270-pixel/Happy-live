<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use Tests\TestCase;

/**
 * The four shares of a target's dollar are a whole.
 *
 * Host + agency + BD + app must be exactly 100%. The edit screen refused a
 * total ABOVE 100 and accepted anything below, so 55 + 10 + 5 + 5 = 75% saved
 * happily and a quarter of the dollar was assigned to nobody. Owner,
 * 2026-09-07, who also set the rule for the missing quarter: the app's share
 * is the one that moves - "any percentage that goes up or down, goes up or
 * down from the app's profit".
 *
 * And it was worse than the arithmetic: app_profit_percentage is a disabled
 * field, and a browser does not submit a disabled input, so the value the page
 * had computed for the app never reached the server at all. The check summed
 * three shares while believing it summed four.
 *
 * So the server does not read the app's share. It derives it.
 */
class TargetSharesAlwaysMakeAWholeTest extends TestCase
{
    // The agencies split, card 6: TargetController and its percentage form are gone (the target page takes dollar amounts, no app share,
    // owner 11-11). test_the_app_share_is_derived_on_the_server_not_read_from_the_request, test_three_shares_over_a_hundred_are_refused_by_how_much
    // and test_the_page_shows_the_remainder_on_load_not_only_after_a_keystroke read that form's source and are gone with it. The audit
    // command stays (it moved to Targets in card 4).

    /**
     * UPDATED, adversarial review 2026-09-23 (#154 step 6): this command used
     * to write (`--apply`) directly onto `targets`, which
     * 2026_09_23_030000_make_targets_insert_only_by_generation.php now
     * refuses at the database for any existing row - every `--apply` run
     * would hit SQLSTATE 45000. It is read-only now (see its own docblock for
     * why a rewrite onto TargetGeneration::startNew() was considered and
     * rejected), so this test no longer requires an --apply flag to exist,
     * only that the "three shares alone already exceed 100" refusal survives.
     */
    public function test_a_backfill_exists_and_refuses_to_guess(): void
    {
        $path = base_path('Modules/Targets/Console/BackfillTargetAppShare.php');

        $this->assertFileExists($path, 'مفيش أمر تدقيق لنصيب التطبيق');

        $code = $this->codeOf($path);

        $this->assertStringNotContainsString('--apply', $code,
            'الأمر بقى قراءة بس - --apply هيضرب على تريجر عدم التعديل');
        $this->assertStringContainsString('$refuse', $code,
            'الأمر لازم يرفض الصفوف اللي التلات نسب فيها بيعدّوا 100 بدل ما يخمّن أنهي واحدة يقصّها');
    }

    /** Source with comments stripped, so a rule quoted in a docblock is not read as code. */
    private function codeOf(string $path): string
    {
        $out = '';

        foreach (token_get_all(file_get_contents($path)) as $token) {
            if (is_array($token)) {
                if (in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                    $out .= str_repeat("\n", substr_count($token[1], "\n"));
                    continue;
                }
                $out .= $token[1];
                continue;
            }
            $out .= $token;
        }

        return $out;
    }
}

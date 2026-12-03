<?php

namespace Modules\Events\Tests\Feature;

use Tests\TestCase;

/**
 * The weekly star page after the v35 review: an empty reward row says "not set yet" next to its dash, and the countdown names its units with the
 * whole words (as the charge king page does), not with one letter each.
 */
class WeeklyStarPageV35Test extends TestCase
{

    private function lang(string $module, string $locale): array
    {
        return json_decode((string) file_get_contents(base_path("Modules/{$module}/Resources/lang/{$locale}.json")), true, 512, JSON_THROW_ON_ERROR);
    }

    public function test_an_empty_reward_row_says_it_is_not_set_yet(): void
    {
        $this->assertSame('لم تُحدد بعد', $this->lang('EventWeeklyStar', 'ar')['weekly_star_page_not_set']);
        $this->assertSame('Not set yet', $this->lang('EventWeeklyStar', 'en')['weekly_star_page_not_set']);
    }

    public function test_the_countdown_units_are_the_whole_words_the_charge_king_uses(): void
    {
        $star = $this->lang('EventWeeklyStar', 'ar');
        $king = $this->lang('EventChargeKing', 'ar');

        $this->assertSame(['يوم', 'ساعة', 'دقيقة', 'ثانية'], [$star['weekly_star_page_days'], $star['weekly_star_page_hours'], $star['weekly_star_page_mins'], $star['weekly_star_page_secs']]);
        $this->assertSame(
            [$king['charge_king_page_days'], $king['charge_king_page_hours'], $king['charge_king_page_minutes'], $king['charge_king_page_seconds']],
            [$star['weekly_star_page_days'], $star['weekly_star_page_hours'], $star['weekly_star_page_mins'], $star['weekly_star_page_secs']],
            'the two pages say the same words'
        );
    }
}

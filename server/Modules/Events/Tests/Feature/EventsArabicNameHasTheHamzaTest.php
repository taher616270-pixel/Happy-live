<?php

namespace Modules\Events\Tests\Feature;

use Tests\TestCase;

/**
 * The Arabic name of the events is «الأحداث» (with the hamza) wherever the panel shows it: the menu section, the reports page, the rules page and
 * the gift list of the weekly events. Read from the lang files of the open event features.
 */
class EventsArabicNameHasTheHamzaTest extends TestCase
{
    private const FILES = [
        'Modules/Events/Resources/lang/ar.json',
        'Modules/EventChargeKing/Resources/lang/ar.json',
        'Modules/EventWeeklyStar/Resources/lang/ar.json',
        'Modules/EventWeeklyStar/Resources/lang/ar/admin.php',
        'Modules/EventWeeklyCp/Resources/lang/ar.json',
        'Modules/EventWeeklyCp/Resources/lang/ar/admin.php',
    ];

    public function test_no_arabic_text_of_the_open_event_features_spells_events_without_the_hamza(): void
    {
        foreach (self::FILES as $file) {
            $this->assertStringNotContainsString('الاحداث', (string) file_get_contents(base_path($file)), $file);
        }
    }

    public function test_the_menu_section_and_the_reports_page_read_with_the_hamza(): void
    {
        $ar = json_decode((string) file_get_contents(base_path('Modules/Events/Resources/lang/ar.json')), true);

        $this->assertSame('الأحداث', $ar['events']);
        $this->assertSame('تقارير الأحداث', $ar['event-reports']);
        $this->assertSame('تقارير الأحداث', $ar['Event Report']);
        $this->assertSame('قواعد الأحداث', $ar['Event Rules']);
    }
}

<?php

declare(strict_types=1);

namespace Modules\Profile\Tests\Feature\Social;

use App\Admin\Support\DashboardSections;
use Tests\TestCase;

/**
 * The Overview of the dashboard prints the title of each section through __(): the title of the followers section is a text of this
 * feature, so the Arabic file it ships has to translate it (an admin in Arabic read "Social" above the Top Followers card).
 */
final class DashboardSectionLabelIsTranslatedTest extends TestCase
{
    public function test_the_title_of_the_social_section_has_its_arabic(): void
    {
        $section = DashboardSections::available()['social'] ?? null;
        $this->assertNotNull($section, 'the feature adds its section to the Overview');

        app()->setLocale('ar');

        $this->assertNotSame($section['label'], __($section['label']), 'the title is Arabic for an admin in Arabic');
    }
}

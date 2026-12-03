<?php

declare(strict_types=1);

namespace Modules\AdvancedLogin\Tests\Feature;

use App\Support\I18n\AppBundle;
use App\Support\I18n\TranslationImporter;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * The app reads the Arabic of the account-links lines from the bundle the server builds out of each feature's own file. The app asks
 * for the English text itself as the key: the section title keeps its colon ("Your account is linked to:"), and "Phone number" reads
 * the same whichever of the two files that carry it (advanced sign-in, the phone) the bundle comes from (Khaled's review, 2026-11-04).
 */
final class AdvancedLoginAppTextsTest extends TestCase
{
    use DatabaseTransactions;

    /** @return array<string, string> the Arabic bundle the importer makes when only [$modules] are switched on */
    private function bundleOf(array $modules): array
    {
        // the importer reads only the modules a statuses file enables: switch them on in a throw-away one
        $statuses = tempnam(sys_get_temp_dir(), 'ms');
        file_put_contents($statuses, json_encode(array_fill_keys($modules, true), JSON_THROW_ON_ERROR));
        try {
            TranslationImporter::forApp(null, $statuses)->importOwnedAppAssets(false, refresh: true);
        } finally {
            @unlink($statuses);
        }

        return AppBundle::build('ar');
    }

    public function test_the_section_title_keeps_its_colon_in_the_bundle(): void
    {
        $bundle = $this->bundleOf(['AdvancedLogin']);

        $this->assertSame('حسابك مربوط بـ:', $bundle['Your account is linked to:'] ?? null);
        $this->assertArrayNotHasKey('Your account is linked to', $bundle);
    }

    public function test_phone_number_reads_the_same_from_the_advanced_login_file(): void
    {
        $this->assertSame('رقم الهاتف', $this->bundleOf(['AdvancedLogin'])['Phone number'] ?? null);
    }

    public function test_phone_number_reads_the_same_from_the_phone_file(): void
    {
        $this->assertSame('رقم الهاتف', $this->bundleOf(['LoginPhone'])['Phone number'] ?? null);
    }
}

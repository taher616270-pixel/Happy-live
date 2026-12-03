<?php

declare(strict_types=1);

namespace Tests\Feature\I18n;

use App\Models\Language;
use App\Support\I18n\DefaultLanguageText;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

/**
 * Owner rule (2026-11-06): a form may stop the admin from saving only when the DEFAULT language of the app is the one left empty.
 * DefaultLanguageText::rules() is what a field of one language (name_en, name_ar...) takes instead of a fixed 'required'.
 */
final class DefaultLanguageRequiredTest extends TestCase
{
    use DatabaseTransactions;

    private function defaultIs(string $code): void
    {
        DB::table('languages')->delete();
        foreach (['en', 'ar', 'ru'] as $c) {
            DB::table('languages')->insert([
                'code' => $c, 'name' => $c, 'native_name' => $c, 'direction' => 'LTR',
                'is_enabled' => 1, 'is_default' => $c === $code ? 1 : 0, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        Language::flushRegistry();
    }

    private function passes(string $code, ?string $value): bool
    {
        return Validator::make(['f' => $value], ['f' => DefaultLanguageText::rules($code, ['string', 'max:5'])])->passes();
    }

    public function test_the_default_language_field_is_required(): void
    {
        $this->defaultIs('en');

        $this->assertTrue(DefaultLanguageText::isDefault('en'));
        $this->assertFalse($this->passes('en', null));
        $this->assertFalse($this->passes('en', ''));
        $this->assertTrue($this->passes('en', 'ok'));
    }

    public function test_any_other_language_field_may_stay_empty_but_keeps_its_other_rules(): void
    {
        $this->defaultIs('en');

        $this->assertFalse(DefaultLanguageText::isDefault('ar'));
        $this->assertTrue($this->passes('ar', null));
        $this->assertTrue($this->passes('ar', ''));
        $this->assertFalse($this->passes('ar', 'too long for five'), 'the extra rules still apply when something is typed');
    }

    public function test_it_follows_the_default_language_of_the_app(): void
    {
        $this->defaultIs('ar');

        $this->assertFalse($this->passes('ar', ''));
        $this->assertTrue($this->passes('en', ''));
    }
}

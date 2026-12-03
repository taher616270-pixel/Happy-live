<?php

namespace Tests\Unit\I18n;

use App\Support\I18n\TranslationGuard;
use PHPUnit\Framework\TestCase;

/** I18N-4 / P1: what a translation can do is a subset of what its source can do. Each broken shape is built for real. */
final class TranslationGuardTest extends TestCase
{
    private function codes(string $source, string $text, ?int $max = null): array
    {
        return TranslationGuard::violations($source, $text, $max);
    }

    public function test_markup_in_a_translation_of_a_plain_source_is_refused_in_any_form(): void
    {
        foreach (['<script>alert(1)</script>', 'a < b', 'مرحبا <b>x</b>', "x\n<img src=x onerror=alert(1)>", '&lt;script&gt;alert(1)&lt;/script&gt;', '&#60;b&#62;x'] as $bad) {
            $this->assertContains(TranslationGuard::MARKUP, $this->codes('Hello', $bad), $bad);
        }
    }

    private const POLICY = 'Read <a href="/privacy">our policy</a> now';

    public function test_a_plural_source_takes_a_translation_with_its_own_number_of_forms(): void
    {
        $source = '{1} a day ago|{count} days ago';
        $arabic = '{1} منذ يوم|{2} منذ يومين|[3,10] منذ {count} أيام|[11,*] منذ {count} يوم';

        $this->assertSame([], $this->codes($source, $arabic));
        $this->assertSame([], $this->codes($source, 'منذ {count} يوم'));
        $this->assertContains(TranslationGuard::PLURALS, $this->codes('Hello', '{1} أهلا|[2,*] أهلا بكم'));
        $this->assertContains(TranslationGuard::PLURALS, $this->codes('Hello', 'أهلا|أهلا بكم'));
    }
    public function test_an_app_plural_form_may_say_it_without_the_number_but_never_add_a_placeholder(): void
    {
        foreach (['zero', 'one', 'two', 'few', 'many', 'other'] as $category) {
            $this->assertSame([], $this->codes('{left} days left ' . $category, 'باقي يوم واحد'), $category);
        }
        $this->assertSame([], $this->codes('{left} of {total} days left one', 'باقي يوم واحد من {total}'));
        $this->assertSame([], $this->codes('{left} days left one', 'باقي {left} يوم'));

        $this->assertContains(TranslationGuard::PLACEHOLDERS, $this->codes('{left} days left one', 'باقي {other} يوم'));
        $this->assertContains(TranslationGuard::PLACEHOLDERS, $this->codes('{left} days left one', 'باقي {left} {extra}'));
        $this->assertContains(TranslationGuard::PLACEHOLDERS, $this->codes('{left} days left', 'باقي يوم'), 'a key that is no plural form still keeps its placeholders');
        $this->assertContains(TranslationGuard::PLACEHOLDERS, $this->codes('%s days left one', 'باقي %s %s'));
    }
}

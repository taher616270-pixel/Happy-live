<?php

namespace Tests\Feature\Admin;

use App\Admin\Support\KitLibrary;
use Tests\TestCase;

/**
 * The Kit Library page reads its texts from resources/kit-library/*.kit, which no source scan opens (they are neither Blade nor PHP, and the page calls
 * __() with a variable, so the called-keys guard cannot see the key). This is the guard for them: in Arabic every line the page says (the group, the
 * "when" line, a note, an example's title) has an Arabic entry, and everything a sample SHOWS (card titles, labels, buttons, rows) is Arabic too. What stays
 * Latin is the code (component names, the Blade shown for copying) and a short list of names and units that are written the same in every language.
 */
class KitLibraryTextTest extends TestCase
{
    /**
     * The Latin left in a sample after these are removed is untranslated text. Two sources, and only two: the glossary (App\Support\I18n\Glossary: KEEP and
     * KEEP_FIELD_NAMES, the words that are written in English in every language) and the few file types, units and code words that are not language at all.
     * A word that is neither is a sample that must be translated (resources/lang/ar.json), not a word to add here.
     */
    private const NOT_LANGUAGE = ['PNG', 'JPG', 'MB', 'KB', 'UUID', 'HTML', 'cURL', 'curl', 'GET', 'English', 'Laravel', 'Chart\.js', 'PanelChart', 'lib_[a-z_]+'];

    private static function staysLatin(): string
    {
        $terms = array_merge(\App\Support\I18n\Glossary::KEEP, \App\Support\I18n\Glossary::KEEP_FIELD_NAMES);
        // Token and Webhook are plain English words the glossary keeps in any letter case ("a webhook"); every term may carry a plural s
        foreach (['Token', 'Webhook'] as $word) {
            $terms[] = lcfirst($word);
        }
        usort($terms, fn (string $a, string $b) => strlen($b) <=> strlen($a));
        $glossary = implode('|', array_map(fn (string $t) => preg_quote($t, '~'), $terms));

        return '~(?<![A-Za-z])(?:' . $glossary . '|' . implode('|', self::NOT_LANGUAGE) . ')s?(?![A-Za-z])|https?://\S+|[A-Za-z]+(?:[-_.][A-Za-z]+)*@[A-Za-z.]+~u';
    }

    protected function setUp(): void
    {
        parent::setUp();
        app()->setLocale('ar');
    }

    private function arabic(string $text): bool
    {
        $strings = json_decode((string) file_get_contents(resource_path('lang/ar.json')), true);

        return isset($strings[$text]) && is_string($strings[$text]) && preg_match('/\p{Arabic}/u', $strings[$text]) === 1;
    }

    public function test_every_line_the_page_says_has_an_arabic_entry(): void
    {
        $missing = [];
        foreach (KitLibrary::GROUPS as $group) {
            $this->arabic($group) || $missing[] = $group;
        }
        foreach (KitLibrary::entries() as $entry) {
            foreach (array_filter([$entry['when'], $entry['note']]) as $line) {
                $this->arabic($line) || $missing[] = $entry['key'] . ': ' . $line;
            }
            foreach ($entry['examples'] as $example) {
                $example['title'] === $entry['key'] || $this->arabic($example['title']) || $missing[] = $entry['key'] . ': ' . $example['title'];
            }
        }

        $this->assertSame([], $missing, 'Add these to resources/lang/ar.json (and en.json).');
    }

    public function test_what_every_sample_shows_is_in_arabic(): void
    {
        $latin = [];
        foreach (KitLibrary::entries() as $entry) {
            foreach ($entry['examples'] as $example) {
                $drawn = KitLibrary::render($example['code']);
                $this->assertNull($drawn['error'], $entry['key'] . ' does not render: ' . $drawn['error']);

                foreach ($this->shown($drawn['light']) as $text) {
                    $left = preg_replace(self::staysLatin(), '', $text) ?? $text;
                    if (preg_match('/[A-Za-z]{3,}/', $left) === 1) {
                        $latin[] = $entry['key'] . ': ' . $text;
                    }
                }
            }
        }

        $this->assertSame([], array_values(array_unique($latin)), 'A sample shows English: add the text to resources/lang/ar.json (and en.json); the page says it through KitLibrary::localize.');
    }

    public function test_the_light_sample_has_its_own_light_tokens_on_a_dark_page(): void
    {
        $css = view('css.theme-token-values')->render();
        $this->assertMatchesRegularExpression('~:root,\s*\.light-mode\s*\{~', $css, 'the light scheme must also apply to an element, or a light sample on a dark page is dark');
        $this->assertStringContainsString('pnl-lib__stage light-mode', (string) file_get_contents(resource_path('views/admin/kit_library.blade.php')));
    }

    /** @return list<string> the text of the nodes and of title / placeholder / aria-label of a drawn sample, not its scripts and styles */
    private function shown(string $html): array
    {
        $html = preg_replace('~<(script|style)\b.*?</\1>~is', '', $html) ?? $html;
        $out = [];
        preg_match_all('~>([^<>]+)<~', $html, $nodes);
        preg_match_all('~\b(?:title|placeholder|aria-label)="([^"]*)"~', $html, $attrs);
        preg_match_all('~<input\b(?![^>]*\btype="(?:radio|checkbox|hidden|submit|button|reset|color|range)")[^>]*\bvalue="([^"]*)"~', $html, $values);
        $attrs[1] = array_merge($attrs[1], $values[1]);
        foreach (array_merge($nodes[1], $attrs[1]) as $text) {
            $text = trim(html_entity_decode($text, ENT_QUOTES | ENT_HTML5));
            if ($text !== '') {
                $out[] = $text;
            }
        }

        return $out;
    }
}

<?php

declare(strict_types=1);

namespace Tests\Unit\I18n;

use PHPUnit\Framework\TestCase;

/**
 * The app's texts the base ships are two files that say the same thing: database/i18n/app/keys.json (every key the app asks for) and ar.json
 * (the Arabic of each). A key with no Arabic shows English to an Arabic user; an Arabic text with no key is a string the app dropped that the
 * server still carries (the importer retires a key only when it is in neither file). So they list the same keys, once each, every text filled.
 */
final class ShippedAppTextsAgreeTest extends TestCase
{
    /**
     * @param  list<string>  $keys
     * @param  array<string, string>  $arabic
     * @return array{without_text: list<string>, without_key: list<string>, repeated: list<string>, empty: list<string>}
     */
    private function disagreement(array $keys, array $arabic): array
    {
        $repeated = array_keys(array_filter(array_count_values($keys), static fn (int $n) => $n > 1));

        return [
            'without_text' => array_values(array_diff($keys, array_keys($arabic))),
            'without_key' => array_values(array_diff(array_keys($arabic), $keys)),
            'repeated' => array_map('strval', $repeated),
            'empty' => array_map('strval', array_keys(array_filter($arabic, static fn ($text) => ! is_string($text) || trim($text) === ''))),
        ];
    }

    /** @return array{0: list<string>, 1: array<string, string>} */
    private function shipped(): array
    {
        $dir = dirname(__DIR__, 3) . '/database/i18n/app';
        $keys = json_decode((string) file_get_contents($dir . '/keys.json'), true);
        $arabic = json_decode((string) file_get_contents($dir . '/ar.json'), true);
        $this->assertIsArray($keys['keys'] ?? null);
        $this->assertIsArray($arabic);

        return [$keys['keys'], $arabic];
    }

    public function test_keys_json_and_ar_json_list_the_same_keys_once_each_and_every_text_is_filled(): void
    {
        [$keys, $arabic] = $this->shipped();

        $this->assertGreaterThan(150, count($keys), 'the shipped list is not empty');
        $this->assertSame(
            ['without_text' => [], 'without_key' => [], 'repeated' => [], 'empty' => []],
            $this->disagreement($keys, $arabic),
        );
    }

    public function test_the_guard_sees_a_key_with_no_text_a_text_with_no_key_a_repeated_key_and_an_empty_text(): void
    {
        $seen = $this->disagreement(
            ['Kept', 'No Arabic yet', 'Twice', 'Twice', 'Blank'],
            ['Kept' => 'باقٍ', 'Dropped by the app' => 'سقط', 'Twice' => 'مرتان', 'Blank' => '  '],
        );

        $this->assertSame(['No Arabic yet'], $seen['without_text']);
        $this->assertSame(['Dropped by the app'], $seen['without_key']);
        $this->assertSame(['Twice'], $seen['repeated']);
        $this->assertSame(['Blank'], $seen['empty']);
        $this->assertSame(['without_text' => [], 'without_key' => [], 'repeated' => [], 'empty' => []], $this->disagreement(['A'], ['A' => 'أ']));
    }
}

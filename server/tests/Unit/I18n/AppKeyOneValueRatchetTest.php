<?php

namespace Tests\Unit\I18n;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * One key, one text (owner rule 10-30: one name per concept, in every language).
 *
 * The app's texts come from database/i18n/app/<code>.json (the base) and Modules/<X>/Resources/i18n/app/<code>.json (each feature).
 * TranslationImporter::importAppAssets reads the base first and then the modules in folder order and keeps the LAST text it met for a key
 * ($entries[$hash]['values'][$code] = $text); a database that already holds the key keeps whatever it got first. So a key that two files
 * spell differently shows a different word depending on which features are installed and in which order.
 *
 * The ceiling is the list "keys" in tests/baselines/app-key-one-value-ratchet.json. It only goes down: a key that now has two texts and is
 * not in the file fails, and so does a listed key that now has one text (take it out of the list). Never add a key to make this pass: give
 * the key the same text in every file (the table is _ops/certificate/i18n-one-term-2026-11-04.md), or, when the two files mean two things,
 * give one of them its own key.
 *
 * The one other place a key may stand is "exceptions", and only for a feature the owner has not opened (owner decision 2026-11-04: nobody
 * opens a feature that is not open, so its line cannot change yet). Every row there carries its reason written out, and leaves the list
 * when the feature is opened and its line follows the others. An exception may be written before the second text exists (the branch that
 * brings it is not merged yet), so a row is judged only once every file it names holds the key; a row of "keys" is judged as soon as the
 * files are in the tree, because it records a conflict that is already there.
 */
final class AppKeyOneValueRatchetTest extends TestCase
{
    private const BASELINE = '/tests/baselines/app-key-one-value-ratchet.json';

    /** a file the importer reads as texts of one language: the base's or a feature's */
    private const TEXT_FILE = '#^(?:database/i18n/app|Modules/[^/]+/Resources/i18n/app)/([^/]+)\.json$#';

    /** @var list<string> */
    private array $made = [];

    protected function tearDown(): void
    {
        foreach ($this->made as $dir) {
            self::remove($dir);
        }
        $this->made = [];
    }

    /**
     * (language, key) => [file => text] for every key any file writes with a text.
     *
     * @return array<string, array<string, string>>
     */
    private static function texts(string $root): array
    {
        $files = array_merge(
            glob($root . '/database/i18n/app/*.json') ?: [],
            glob($root . '/Modules/*/Resources/i18n/app/*.json') ?: [],
        );
        $seen = [];
        foreach ($files as $file) {
            $code = basename($file, '.json');
            if (in_array($code, ['keys', 'manifest'], true)) {
                continue; // the importer reads these two as lists, not as texts
            }
            $map = json_decode((string) file_get_contents($file), true);
            if (! is_array($map)) {
                throw new \RuntimeException("{$file} is not a JSON object.");
            }
            $relative = ltrim(str_replace('\\', '/', substr($file, strlen($root))), '/');
            foreach ($map as $key => $text) {
                if (is_string($text) && $text !== '') { // an empty text is no text for the importer either
                    $seen[$code . ' ' . $key][$relative] = $text;
                }
            }
        }

        return $seen;
    }

    /**
     * @param  array<string, array<string, string>>  $texts
     * @return array<string, array<string, string>> the keys that two files give different texts
     */
    private static function conflictsIn(array $texts): array
    {
        $found = array_filter($texts, static fn (array $files): bool => count($files) > 1 && count(array_unique($files)) > 1);
        ksort($found);

        return $found;
    }

    /** @return array<string, array<string, string>> (language, key) => [file => text] for every key that two files give different texts */
    private static function conflicts(string $root): array
    {
        return self::conflictsIn(self::texts($root));
    }

    /**
     * What is wrong with a baseline file (empty when it is sound): the two lists the tests trust have to say what they mean.
     *
     * @return list<string>
     */
    private static function problemsOf(mixed $decoded): array
    {
        if (! is_array($decoded)) {
            return ['the baseline is not a JSON object'];
        }
        $problems = [];
        foreach (['keys', 'exceptions'] as $section) {
            if (! is_array($decoded[$section] ?? null) || ! array_is_list($decoded[$section])) {
                $problems[] = "\"{$section}\" is missing or is not a list (write [] when there is nothing in it)";
            }
        }
        if ($problems !== []) {
            return $problems;
        }
        if (($decoded['total'] ?? null) !== count($decoded['keys'])) {
            $problems[] = '"total" is ' . json_encode($decoded['total'] ?? null) . ' but "keys" lists ' . count($decoded['keys']) . ' rows';
        }

        $placed = [];
        foreach (['keys' => false, 'exceptions' => true] as $section => $needsReason) {
            foreach ($decoded[$section] as $n => $row) {
                $lang = is_array($row) ? ($row['lang'] ?? null) : null;
                $key = is_array($row) ? ($row['key'] ?? null) : null;
                if (! is_string($lang) || $lang === '' || ! is_string($key) || $key === '') {
                    $problems[] = "\"{$section}\" row {$n} needs a \"lang\" and a \"key\", both text";

                    continue;
                }
                $id = "{$lang} {$key}";
                if (isset($placed[$id])) {
                    $problems[] = $placed[$id] === $section
                        ? "[{$id}] is listed twice in \"{$section}\""
                        : "[{$id}] is listed in both \"{$placed[$id]}\" and \"{$section}\"";
                }
                $placed[$id] ??= $section;

                $files = is_array($row['files'] ?? null) && array_is_list($row['files']) ? $row['files'] : [];
                foreach ($files as $file) {
                    if (! is_string($file) || preg_match(self::TEXT_FILE, $file, $m) !== 1 || $m[1] !== $lang) {
                        $problems[] = "\"{$section}\" [{$id}]: " . json_encode($file) . " is not a text file of the language \"{$lang}\" (database/i18n/app/{$lang}.json or Modules/<Feature>/Resources/i18n/app/{$lang}.json)";
                    }
                }
                if (count(array_unique(array_filter($files, 'is_string'))) < 2) {
                    $problems[] = "\"{$section}\" [{$id}]: a conflict is between at least two different files";
                }

                if ($needsReason && (! is_string($row['reason'] ?? null) || preg_match('/\S/u', $row['reason']) !== 1)) {
                    $problems[] = "\"{$section}\" [{$id}]: the \"reason\" is required (who decided, which feature is closed, when the row leaves)";
                }
            }
        }

        return $problems;
    }

    /** @return array{keys: list<array{lang: string, key: string, files: list<string>}>, exceptions: list<array{lang: string, key: string, files: list<string>, reason: string}>} */
    private static function baseline(): array
    {
        $decoded = json_decode((string) file_get_contents(dirname(__DIR__, 3) . self::BASELINE), true);

        return ['keys' => $decoded['keys'], 'exceptions' => $decoded['exceptions']];
    }

    /**
     * @param  list<array{lang: string, key: string}>  $rows
     * @return array<string, true>
     */
    private static function idsOf(array $rows): array
    {
        $ids = [];
        foreach ($rows as $row) {
            $ids[$row['lang'] . ' ' . $row['key']] = true;
        }

        return $ids;
    }

    /**
     * @param  array{keys: list<array{lang: string, key: string}>, exceptions: list<array{lang: string, key: string}>}  $baseline
     * @return array<string, array<string, string>> the conflicts of the tree that neither the ceiling nor an exception covers
     */
    private static function newConflicts(string $root, array $baseline): array
    {
        return array_diff_key(self::conflicts($root), self::idsOf($baseline['keys']), self::idsOf($baseline['exceptions']));
    }

    /**
     * The rows of each list that no longer describe two texts, so they have to leave. The ceiling records a conflict that is already there:
     * a row is over as soon as the key has one text, even when a file dropped the key (it was given its own name). An exception may be
     * written before the branch that brings its second text is merged, and until then a file of the row does not hold the key: such a row
     * is waiting, not over.
     *
     * @param  array{keys: list<array{lang: string, key: string, files: list<string>}>, exceptions: list<array{lang: string, key: string, files: list<string>}>}  $baseline
     * @return array{keys: list<string>, exceptions: list<string>} the ids of the rows to take out
     */
    private static function outgrown(string $root, array $baseline): array
    {
        return [
            'keys' => self::judged($root, $baseline['keys'], false),
            'exceptions' => self::judged($root, $baseline['exceptions'], true),
        ];
    }

    /**
     * A row is judged only when every file it names is in the tree (a feature that is not installed says nothing), and, with
     * $everyFileMustHoldTheKey, only when each of them holds the key.
     *
     * @param  list<array{lang: string, key: string, files: list<string>}>  $rows
     * @return list<string> the ids of the rows whose key has one text in the files that are there
     */
    private static function judged(string $root, array $rows, bool $everyFileMustHoldTheKey): array
    {
        $texts = self::texts($root);
        $conflicts = self::conflictsIn($texts);
        $over = [];
        foreach ($rows as $row) {
            $id = $row['lang'] . ' ' . $row['key'];
            foreach ($row['files'] as $file) {
                if (! is_file($root . '/' . $file) || ($everyFileMustHoldTheKey && ! isset($texts[$id][$file]))) {
                    continue 2;
                }
            }
            if (! isset($conflicts[$id])) {
                $over[] = $id;
            }
        }

        return $over;
    }

    private static function describe(string $id, array $texts): string
    {
        $lines = [];
        foreach ($texts as $file => $text) {
            $lines[] = "      {$file} = «{$text}»";
        }

        return "  [{$id}]\n" . implode("\n", $lines);
    }

    // -- the tree as it is ------------------------------------------------------------------------------------------------------------

    public function test_no_key_has_a_new_second_text(): void
    {
        $new = self::newConflicts(dirname(__DIR__, 3), self::baseline());

        $this->assertSame(
            [],
            array_keys($new),
            "A key got two different texts in two files (the app would show whichever file the importer meets last). Give it one text everywhere"
            . " (an \"exceptions\" row with its reason is for a feature the owner has not opened, and only by the owner's decision):\n"
            . implode("\n", array_map(fn ($id) => self::describe($id, $new[$id]), array_keys($new))),
        );
    }

    public function test_a_key_that_was_fixed_leaves_the_baseline(): void
    {
        $fixed = self::outgrown(dirname(__DIR__, 3), self::baseline())['keys'];

        $this->assertSame([], $fixed, 'These keys have one text now: remove them from "keys" in tests/baselines/app-key-one-value-ratchet.json (and lower "total").');
    }

    public function test_an_exception_that_was_fixed_leaves_the_baseline(): void
    {
        $over = self::outgrown(dirname(__DIR__, 3), self::baseline())['exceptions'];

        $this->assertSame([], $over, 'These exceptions are over, every file they name has the same text now: remove them from "exceptions" in tests/baselines/app-key-one-value-ratchet.json.');
    }

    public function test_the_baseline_file_is_sound(): void
    {
        $decoded = json_decode((string) file_get_contents(dirname(__DIR__, 3) . self::BASELINE), true);

        $this->assertSame([], self::problemsOf($decoded));
    }

    // -- finding the conflicts --------------------------------------------------------------------------------------------------------

    public function test_two_files_that_spell_a_key_differently_are_found(): void
    {
        $root = $this->tree([
            'Modules/Chat/Resources/i18n/app/ar.json' => ['Edit' => 'تعديل', 'Block user' => 'حظر المستخدم'],
            'Modules/Family/Resources/i18n/app/ar.json' => ['Edit' => 'تحرير', 'Block user' => 'حظر المستخدم'],
        ]);

        $found = self::conflicts($root);

        $this->assertSame(['ar Edit'], array_keys($found));
        $this->assertSame(
            ['Modules/Chat/Resources/i18n/app/ar.json' => 'تعديل', 'Modules/Family/Resources/i18n/app/ar.json' => 'تحرير'],
            $found['ar Edit'],
        );
    }

    public function test_the_base_file_counts_like_a_feature_file(): void
    {
        $root = $this->tree([
            'database/i18n/app/ar.json' => ['WhatsApp' => 'WhatsApp'],
            'Modules/Chat/Resources/i18n/app/ar.json' => ['WhatsApp' => 'واتساب'],
        ]);

        $this->assertSame(['ar WhatsApp'], array_keys(self::conflicts($root)));
    }

    public function test_three_files_with_one_odd_text_are_one_conflict(): void
    {
        $root = $this->tree([
            'Modules/A/Resources/i18n/app/ar.json' => ['Coins' => 'عملات'],
            'Modules/B/Resources/i18n/app/ar.json' => ['Coins' => 'عملات'],
            'Modules/C/Resources/i18n/app/ar.json' => ['Coins' => 'كوينز'],
        ]);

        $found = self::conflicts($root);

        $this->assertSame(['ar Coins'], array_keys($found));
        $this->assertCount(3, $found['ar Coins']);
    }

    public function test_the_same_text_in_two_files_is_no_conflict(): void
    {
        $root = $this->tree([
            'Modules/A/Resources/i18n/app/ar.json' => ['Cancel' => 'إلغاء'],
            'Modules/B/Resources/i18n/app/ar.json' => ['Cancel' => 'إلغاء'],
        ]);

        $this->assertSame([], self::conflicts($root));
    }

    public function test_another_language_is_another_key(): void
    {
        $root = $this->tree([
            'Modules/A/Resources/i18n/app/ar.json' => ['Cancel' => 'إلغاء'],
            'Modules/B/Resources/i18n/app/en.json' => ['Cancel' => 'Dismiss'],
        ]);

        $this->assertSame([], self::conflicts($root));
    }

    public function test_the_key_list_and_the_manifest_are_not_texts(): void
    {
        // each of the two names is held by two files that disagree, so a name that were read as a language would show as a conflict
        $root = $this->tree([
            'database/i18n/app/keys.json' => ['Cancel' => 'x'],
            'Modules/A/Resources/i18n/app/keys.json' => ['Cancel' => 'y'],
            'Modules/A/Resources/i18n/app/manifest.json' => ['Cancel' => 'w'],
            'Modules/B/Resources/i18n/app/manifest.json' => ['Cancel' => 'z'],
            'Modules/B/Resources/i18n/app/ar.json' => ['Cancel' => 'إلغاء'],
        ]);

        $this->assertSame([], self::conflicts($root));
    }

    public function test_an_empty_text_does_not_compete(): void
    {
        $root = $this->tree([
            'Modules/A/Resources/i18n/app/ar.json' => ['Cancel' => ''],
            'Modules/B/Resources/i18n/app/ar.json' => ['Cancel' => 'إلغاء'],
        ]);

        $this->assertSame([], self::conflicts($root));
    }

    public function test_a_file_that_is_not_json_is_an_error_not_silence(): void
    {
        $root = $this->tree(['Modules/A/Resources/i18n/app/ar.json' => '{ not json']);

        $this->expectException(\RuntimeException::class);
        self::conflicts($root);
    }

    // -- what the two lists cover -----------------------------------------------------------------------------------------------------

    public function test_a_conflict_that_neither_list_covers_is_new(): void
    {
        $root = $this->editConflict();

        $this->assertSame(['ar Edit'], array_keys(self::newConflicts($root, ['keys' => [], 'exceptions' => []])));
    }

    public function test_the_ceiling_covers_the_conflict_it_lists(): void
    {
        $root = $this->editConflict();

        $this->assertSame([], self::newConflicts($root, ['keys' => [self::editRow()], 'exceptions' => []]));
    }

    public function test_an_exception_covers_the_conflict_it_lists(): void
    {
        $root = $this->editConflict();

        $this->assertSame([], self::newConflicts($root, ['keys' => [], 'exceptions' => [self::editRow()]]));
    }

    public function test_an_exception_covers_its_own_key_and_no_other(): void
    {
        $root = $this->tree([
            'Modules/Chat/Resources/i18n/app/ar.json' => ['Edit' => 'تعديل', 'Block user' => 'حظر المستخدم'],
            'Modules/Family/Resources/i18n/app/ar.json' => ['Edit' => 'تحرير', 'Block user' => 'منع المستخدم'],
        ]);

        $new = self::newConflicts($root, ['keys' => [], 'exceptions' => [self::editRow()]]);

        $this->assertSame(['ar Block user'], array_keys($new));
    }

    // -- the rows that must leave -----------------------------------------------------------------------------------------------------

    /** the baseline with [row] in the list "keys" and nothing in "exceptions" */
    private static function asCeiling(array $row): array
    {
        return ['keys' => [$row], 'exceptions' => []];
    }

    /** the baseline with [row] in the list "exceptions" and nothing in "keys" */
    private static function asException(array $row): array
    {
        return ['keys' => [], 'exceptions' => [$row]];
    }

    public function test_a_listed_key_whose_files_now_agree_is_outgrown(): void
    {
        $root = $this->tree([
            'Modules/Chat/Resources/i18n/app/ar.json' => ['Edit' => 'تعديل'],
            'Modules/Family/Resources/i18n/app/ar.json' => ['Edit' => 'تعديل'],
        ]);

        $this->assertSame(['keys' => ['ar Edit'], 'exceptions' => []], self::outgrown($root, self::asCeiling(self::editRow())));
    }

    public function test_an_exception_whose_files_now_agree_is_over(): void
    {
        $root = $this->tree([
            'Modules/Chat/Resources/i18n/app/ar.json' => ['Edit' => 'تعديل'],
            'Modules/Family/Resources/i18n/app/ar.json' => ['Edit' => 'تعديل'],
        ]);

        $this->assertSame(['keys' => [], 'exceptions' => ['ar Edit']], self::outgrown($root, self::asException(self::editRow())));
    }

    public function test_a_row_whose_key_still_has_two_texts_stays_in_either_list(): void
    {
        $root = $this->editConflict();

        $this->assertSame(['keys' => [], 'exceptions' => []], self::outgrown($root, self::asCeiling(self::editRow())));
        $this->assertSame(['keys' => [], 'exceptions' => []], self::outgrown($root, self::asException(self::editRow())));
    }

    public function test_a_file_that_does_not_hold_the_key_ends_a_ceiling_row_but_only_makes_an_exception_wait(): void
    {
        // Chat is installed and has no Edit, Family has «تحرير»: the state before hana/dm-edit-srv is merged. In the ceiling the conflict
        // is supposed to be there, so one text means the row is over (a key given its own name, CP and CP relation); an exception is
        // written ahead of the branch that brings the second text, so it waits for it.
        $root = $this->tree([
            'Modules/Chat/Resources/i18n/app/ar.json' => ['Block user' => 'حظر المستخدم'],
            'Modules/Family/Resources/i18n/app/ar.json' => ['Edit' => 'تحرير'],
        ]);

        $this->assertSame(['keys' => ['ar Edit'], 'exceptions' => []], self::outgrown($root, self::asCeiling(self::editRow())));
        $this->assertSame(['keys' => [], 'exceptions' => []], self::outgrown($root, self::asException(self::editRow())));
    }

    public function test_a_row_with_a_file_that_is_not_in_the_tree_says_nothing(): void
    {
        // a feature that is not installed: the file that is there holds the key, and the row is neither over nor broken
        $root = $this->tree(['Modules/Chat/Resources/i18n/app/ar.json' => ['Edit' => 'تعديل']]);

        $this->assertSame(['keys' => [], 'exceptions' => []], self::outgrown($root, self::asCeiling(self::editRow())));
        $this->assertSame(['keys' => [], 'exceptions' => []], self::outgrown($root, self::asException(self::editRow())));
    }

    public function test_each_list_is_judged_on_its_own_rows(): void
    {
        $root = $this->tree([
            'Modules/Chat/Resources/i18n/app/ar.json' => ['Edit' => 'تعديل', 'Block user' => 'حظر المستخدم'],
            'Modules/Family/Resources/i18n/app/ar.json' => ['Edit' => 'تعديل', 'Block user' => 'حظر المستخدم'],
        ]);
        $block = ['lang' => 'ar', 'key' => 'Block user', 'files' => self::editRow()['files']];

        $over = self::outgrown($root, ['keys' => [self::editRow()], 'exceptions' => [$block]]);

        $this->assertSame(['keys' => ['ar Edit'], 'exceptions' => ['ar Block user']], $over);
    }

    // -- the baseline file itself -----------------------------------------------------------------------------------------------------

    public function test_a_sound_baseline_has_no_problem(): void
    {
        $this->assertSame([], self::problemsOf(self::soundBaseline()));
    }

    /** @param callable(array): array $break turns the sound baseline into one broken in exactly one way */
    #[DataProvider('brokenBaselines')]
    public function test_a_baseline_that_is_not_sound_is_reported(callable $break, string $says): void
    {
        $problems = self::problemsOf($break(self::soundBaseline()));

        $this->assertNotSame([], $problems);
        $this->assertStringContainsString($says, implode("\n", $problems));
    }

    /** @return array<string, array{0: callable(array): array, 1: string}> */
    public static function brokenBaselines(): array
    {
        $chat = 'Modules/Chat/Resources/i18n/app/ar.json';
        $family = 'Modules/Family/Resources/i18n/app/ar.json';

        return [
            'the total is not the number of keys' => [static function (array $b): array {
                $b['total'] = 2;

                return $b;
            }, '"total" is 2 but "keys" lists 1 rows'],
            'no total' => [static function (array $b): array {
                unset($b['total']);

                return $b;
            }, '"total" is null'],
            'no list of keys' => [static function (array $b): array {
                unset($b['keys']);

                return $b;
            }, '"keys" is missing'],
            'no list of exceptions' => [static function (array $b): array {
                unset($b['exceptions']);

                return $b;
            }, '"exceptions" is missing'],
            'exceptions that are an object' => [static function (array $b): array {
                $b['exceptions'] = ['ar Edit' => $b['exceptions'][0]];

                return $b;
            }, '"exceptions" is missing or is not a list'],
            'an exception with no reason' => [static function (array $b): array {
                unset($b['exceptions'][0]['reason']);

                return $b;
            }, 'the "reason" is required'],
            'an exception with an empty reason' => [static function (array $b): array {
                $b['exceptions'][0]['reason'] = '';

                return $b;
            }, 'the "reason" is required'],
            'an exception with a blank reason' => [static function (array $b): array {
                $b['exceptions'][0]['reason'] = " \n\t ";

                return $b;
            }, 'the "reason" is required'],
            'an exception whose reason is not text' => [static function (array $b): array {
                $b['exceptions'][0]['reason'] = ['closed'];

                return $b;
            }, 'the "reason" is required'],
            'a row with one file' => [static function (array $b) use ($chat): array {
                $b['keys'][0]['files'] = [$chat];

                return $b;
            }, 'at least two different files'],
            'a row that names one file twice' => [static function (array $b) use ($chat): array {
                $b['exceptions'][0]['files'] = [$chat, $chat];

                return $b;
            }, 'at least two different files'],
            'a row with no files' => [static function (array $b): array {
                unset($b['keys'][0]['files']);

                return $b;
            }, 'at least two different files'],
            'a file that is not an app text file' => [static function (array $b) use ($chat): array {
                $b['keys'][0]['files'] = [$chat, 'Modules/Family/Resources/lang/ar.json'];

                return $b;
            }, 'is not a text file of the language "ar"'],
            'a file of another language' => [static function (array $b) use ($chat): array {
                $b['exceptions'][0]['files'] = [$chat, 'Modules/Family/Resources/i18n/app/en.json'];

                return $b;
            }, 'is not a text file of the language "ar"'],
            'a file that is not a path' => [static function (array $b) use ($chat): array {
                $b['keys'][0]['files'] = [$chat, 7];

                return $b;
            }, 'is not a text file of the language "ar"'],
            'a key listed twice' => [static function (array $b): array {
                $b['total'] = 2;
                $b['keys'][] = $b['keys'][0];

                return $b;
            }, 'is listed twice in "keys"'],
            'an exception listed twice' => [static function (array $b): array {
                $b['exceptions'][] = $b['exceptions'][0];

                return $b;
            }, 'is listed twice in "exceptions"'],
            'a key in both lists' => [static function (array $b) use ($chat, $family): array {
                $b['keys'][0] = ['lang' => 'ar', 'key' => 'Edit', 'files' => [$chat, $family]];

                return $b;
            }, 'is listed in both "keys" and "exceptions"'],
            'a row with no key' => [static function (array $b): array {
                $b['keys'][0]['key'] = '';

                return $b;
            }, 'needs a "lang" and a "key"'],
            'a row with no language' => [static function (array $b): array {
                unset($b['exceptions'][0]['lang']);

                return $b;
            }, 'needs a "lang" and a "key"'],
            'a baseline with nothing in it' => [static fn (array $b): array => [], '"keys" is missing'],
        ];
    }

    public function test_a_file_that_is_not_a_baseline_is_reported(): void
    {
        $this->assertSame(['the baseline is not a JSON object'], self::problemsOf(null));
        $this->assertSame(['the baseline is not a JSON object'], self::problemsOf('{ not json'));
    }

    /** @return array{total: int, keys: list<array>, exceptions: list<array>} a baseline with nothing wrong in it */
    private static function soundBaseline(): array
    {
        return [
            'about' => 'x',
            'total' => 1,
            'keys' => [['lang' => 'ar', 'key' => 'Coins', 'files' => ['Modules/Family/Resources/i18n/app/ar.json', 'Modules/Vip/Resources/i18n/app/ar.json']]],
            'exceptions' => [array_merge(self::editRow(), ['reason' => 'Family is closed (owner decision 2026-11-04); the row leaves when it is opened.'])],
        ];
    }

    /** @return array{lang: string, key: string, files: list<string>} the row the baseline holds for Chat's «تعديل» against Family's «تحرير» */
    private static function editRow(): array
    {
        return ['lang' => 'ar', 'key' => 'Edit', 'files' => ['Modules/Chat/Resources/i18n/app/ar.json', 'Modules/Family/Resources/i18n/app/ar.json']];
    }

    /** a tree in which Chat and Family spell Edit differently, as they will once hana/dm-edit-srv is merged */
    private function editConflict(): string
    {
        return $this->tree([
            'Modules/Chat/Resources/i18n/app/ar.json' => ['Edit' => 'تعديل'],
            'Modules/Family/Resources/i18n/app/ar.json' => ['Edit' => 'تحرير'],
        ]);
    }

    /** @param array<string, array<string, string>|string> $files path => map (written as JSON) or the raw text */
    private function tree(array $files): string
    {
        $root = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'i18n-one-value-' . bin2hex(random_bytes(6));
        foreach ($files as $path => $content) {
            $full = $root . '/' . $path;
            if (! is_dir(dirname($full))) {
                mkdir(dirname($full), 0777, true);
            }
            file_put_contents($full, is_array($content) ? json_encode($content, JSON_UNESCAPED_UNICODE) : $content);
        }
        $this->made[] = $root;

        return $root;
    }

    /** Deletes a folder this test made, and only that: inside the system temp folder, under our own name, never by a glob. */
    private static function remove(string $dir): void
    {
        $real = realpath($dir);
        $temp = realpath(sys_get_temp_dir());
        if ($real === false || $temp === false || ! str_starts_with($real, $temp . DIRECTORY_SEPARATOR) || ! str_starts_with(basename($real), 'i18n-one-value-')) {
            return;
        }
        $items = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($real, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($items as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($real);
    }
}

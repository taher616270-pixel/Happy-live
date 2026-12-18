<?php

namespace App\Support\I18n;

use App\Models\I18n\TranslationKey;
use App\Models\I18n\TranslationValue;
use App\Models\Language;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * I18N-2: loads the language files (and the app's own key list) into translation_keys / translation_values.
 *
 *  - insert-only by default: a key or value that is already there is left alone, so running it twice changes nothing;
 *  - $refresh (i18n:sync) additionally rewrites a value whose origin is still "file" when the file changed, never one an
 *    admin, the AI or a sheet wrote, and retires keys that left the code (status orphan, never deleted);
 *  - a language that is not in `languages`, or was deleted, is skipped, so a deleted language does not come back from its file;
 *  - dry-run counts exactly what the real run would write, then writes nothing.
 */
class TranslationImporter
{
    /** groups that belong to the panel by their name (`admin` is laravel-admin's own, `dashboard` the panel's messages): a stray call from shared code never puts them in the app tab */
    private const PANEL_GROUPS = ['admin', 'dashboard', 'grid_filters', 'translations_screen'];

    private const CHUNK = 1000;

    /** `{name}` and `:name`: what a key carries that is no word to translate */
    private const PLACEHOLDERS = '/\{[A-Za-z_][A-Za-z0-9_.]*\}|(?<![A-Za-z0-9]):[A-Za-z_][A-Za-z0-9_]*/';

    /** the app's own files are a few hundred KB; anything beyond this is not one */
    private const MAX_JSON_BYTES = 20 * 1024 * 1024;

    /** the framework asks for these by itself (validation errors, throttling, password reset), and the API builds `errors.<code>` at run time, so no literal in the code names them */
    private const FRAMEWORK_GROUPS = ['validation', 'auth', 'passwords', 'pagination', 'errors'];

    /** @param array<string, string> $moduleLangDirs namespace => absolute Resources/lang directory */
    public function __construct(
        private readonly string $langPath,
        private readonly array $moduleLangDirs,
        private readonly array $scanRoots,
        private readonly string $basePath,
        /** @var list<string> absolute `Resources/i18n/app` directories of the enabled features (the app texts a feature owns) */
        private readonly array $moduleAppDirs = [],
    ) {
    }

    /**
     * @param string|null $modulesPath   the Modules folder (default: this install's)
     * @param string|null $statusesFile  the switch file (default: this install's). The switches are read from the file itself, not from the
     *                                   module loader: it keeps them in memory from boot, so a feature that feature:install enabled a moment
     *                                   ago in this same process would still look off and its keys would never be imported.
     */
    public static function forApp(?string $modulesPath = null, ?string $statusesFile = null): self
    {
        $modulesPath ??= base_path('Modules');
        $statusesFile ??= (string) config('modules.activators.file.statuses-file', base_path('modules_statuses.json'));
        $enabled = (new \App\Features\ModuleStatuses($statusesFile, $modulesPath))->all();
        $modules = [];
        $appDirs = [];
        $roots = [base_path('app'), resource_path('views'), base_path('routes')];
        // the enabled modules only: a feature's keys come with the feature (a base installed alone imports none of them), and only its
        // code decides where a key shows - a closed module never moves a key into a tab
        foreach (glob($modulesPath . '/*', GLOB_ONLYDIR) ?: [] as $moduleDir) {
            if (($enabled[basename($moduleDir)] ?? false) !== true) {
                continue;
            }
            $roots[] = $moduleDir;
            if (is_dir($moduleDir . '/Resources/i18n/app')) {
                $appDirs[] = $moduleDir . '/Resources/i18n/app';
            }
            if (is_dir($moduleDir . '/Resources/lang')) {
                $modules[strtolower(basename($moduleDir))] = $moduleDir . '/Resources/lang';
            }
        }

        return new self(
            resource_path('lang'),
            $modules,
            $roots,
            base_path(),
            $appDirs,
        );
    }

    /** @return array<string, mixed> the counters, and (not on dry-run) the languages whose bundle changed are already published */
    public function importFiles(bool $dryRun, bool $refresh, bool $force = false): array
    {
        $codes = Language::query()->pluck('code')->all();
        if (! $dryRun) {
            KeyRelocations::run($this->moduleLangDirs);
        }
        [$entries, $report] = $this->collectFiles($codes);

        $scan = $this->canonicalScan(TranslationUsageScanner::scan($this->scanRoots, $this->basePath));
        foreach ($entries as &$entry) {
            $literal = $entry['group'] === null ? $entry['key'] : (($entry['ns'] !== '*' ? $entry['ns'] . '::' : '') . $entry['group'] . '.' . $entry['key']);
            $entry['panel'] = isset($scan['panel'][$literal]);
            $entry['api'] = ! in_array($entry['group'], self::PANEL_GROUPS, true)
                && (isset($scan['api'][$literal]) || in_array($entry['group'], self::FRAMEWORK_GROUPS, true));
        }
        unset($entry);

        return $this->write($entries, $report, $dryRun, $refresh, orphanSources: [TranslationKey::SOURCE_JSON, TranslationKey::SOURCE_PHP_GROUP], force: $force);
    }

    /**
     * The code names a module's texts by the namespace its provider registered; the entries carry the database's (the folder's) name. A scanned
     * literal `word_filter::errors.x` is the entry `wordfilter` / `errors` / `x`, so it is renamed before the entries are classified, or every
     * text of a module whose provider spells its namespace differently would read as unused (neither panel nor api).
     *
     * @param array<string, array<string, mixed>> $scan
     * @return array<string, array<string, mixed>>
     */
    private function canonicalScan(array $scan): array
    {
        try {
            $aliases = new NamespaceAliases(app('translator')->getLoader()->namespaces());
        } catch (\Throwable) {
            return $scan;
        }

        foreach ($scan as $area => $literals) {
            if (! is_array($literals)) {
                continue;
            }
            $renamed = [];
            foreach ($literals as $literal => $value) {
                $pos = is_string($literal) ? strpos($literal, '::') : false;
                if ($pos !== false) {
                    $literal = $aliases->canonical(substr($literal, 0, $pos)) . substr($literal, $pos);
                }
                $renamed[$literal] = $value;
            }
            $scan[$area] = $renamed;
        }

        return $scan;
    }

    /**
     * The app's own keys. $dir holds `<code>.json` (key => text) per language and optionally `keys.json`, a list of every key;
     * without it the keys are the union of what the language files carry. The enabled features add the `<code>.json` files of their
     * own `Resources/i18n/app`, so a feature's app texts arrive with the feature and, being unseen once it is off, are retired with it.
     *
     * @return array<string, mixed>
     */
    public function importAppAssets(string $dir, bool $dryRun, bool $refresh, bool $force = false): array
    {
        $codes = Language::query()->pluck('code')->all();
        $report = $this->emptyReport();
        $entries = [];

        $listed = null;
        if (is_file($dir . '/keys.json')) {
            $listed = json_decode((string) file_get_contents($dir . '/keys.json'), true);
            // either a bare list, or the exporter's {"version":1,"source":"app","keys":[...]}
            if (is_array($listed) && ! array_is_list($listed) && ($listed['version'] ?? null) === 1 && is_array($listed['keys'] ?? null)) {
                $listed = $listed['keys'];
            }
            if (! is_array($listed) || ! array_is_list($listed)) {
                throw new \InvalidArgumentException('keys.json must be a JSON list of keys, or {"version":1,"keys":[...]}.');
            }
        }

        foreach ([$dir, ...$this->moduleAppDirs] as $assetDir) {
            foreach (glob($assetDir . '/*.json') ?: [] as $file) {
                $code = basename($file, '.json');
                if (in_array($code, ['keys', 'manifest'], true)) {
                    continue;
                }
                if (! in_array($code, $codes, true)) {
                    $report['skipped_languages'][] = $code;

                    continue;
                }
                if (filesize($file) > self::MAX_JSON_BYTES) {
                    throw new \InvalidArgumentException("{$file} is larger than " . self::MAX_JSON_BYTES . ' bytes.');
                }
                $map = json_decode((string) file_get_contents($file), true);
                if (! is_array($map)) {
                    throw new \InvalidArgumentException("{$file} is not a JSON object.");
                }
                foreach ($map as $key => $text) {
                    $key = (string) $key;
                    $hash = TranslationText::keyHash(TranslationText::APP_NAMESPACE, null, $key);
                    $entries[$hash] ??= $this->entry(TranslationText::APP_NAMESPACE, null, $key, TranslationKey::SOURCE_APP_ASSET);
                    if (is_string($text) && $text !== '') {
                        $entries[$hash][self::repeatsItsKey($text, $key) ? self::keptTermBucket($code, $key) : 'values'][$code] = $text;
                        $entries[$hash]['files'][$code] = $file;
                    }
                }
            }
        }

        foreach ($listed ?? [] as $key) {
            if (is_string($key) && $key !== '') {
                $entries[TranslationText::keyHash(TranslationText::APP_NAMESPACE, null, $key)] ??= $this->entry(TranslationText::APP_NAMESPACE, null, $key, TranslationKey::SOURCE_APP_ASSET);
            }
        }

        foreach ($entries as &$entry) {
            $entry['bundle'] = true;
        }
        unset($entry);

        // keys.json is the whole list the app asks for: an app key that is not in it any more (and in no language file) was dropped from the app
        return $this->write($entries, $report, $dryRun, $refresh, orphanSources: $listed === null ? [] : [TranslationKey::SOURCE_APP_ASSET], force: $force, retireBundle: true);
    }

    /**
     * The app texts this server owns: the base's own (`database/i18n/app`, shipped with the code) plus those of every enabled feature.
     * One call for the first seed, for an update (refresh) and for a feature that comes or goes.
     *
     * @return array<string, mixed>
     */
    public function importOwnedAppAssets(bool $dryRun, bool $refresh, bool $force = false): array
    {
        return $this->importAppAssets(database_path('i18n/app'), $dryRun, $refresh, $force);
    }

    // -- collecting -----------------------------------------------------------------------------------------------------

    /** @param list<string> $codes */
    private function collectFiles(array $codes): array
    {
        $report = $this->emptyReport();
        $entries = [];

        $seenCodes = [];
        foreach (glob($this->langPath . '/*.json') ?: [] as $f) {
            $seenCodes[basename($f, '.json')] = true;
        }
        foreach (glob($this->langPath . '/*', GLOB_ONLYDIR) ?: [] as $d) {
            $seenCodes[basename($d)] = true;
        }
        foreach ($this->moduleLangDirs as $dir) {
            foreach (glob($dir . '/*.json') ?: [] as $f) {
                $seenCodes[basename($f, '.json')] = true;
            }
            foreach (glob($dir . '/*', GLOB_ONLYDIR) ?: [] as $d) {
                $seenCodes[basename($d)] = true;
            }
        }
        unset($seenCodes['vendor'], $seenCodes['modules']);

        foreach (array_keys($seenCodes) as $code) {
            if (! in_array($code, $codes, true)) {
                $report['skipped_languages'][] = (string) $code;

                continue;
            }

            // the module JSON first, the main one last: the same precedence FileLoader::loadJsonPaths gives
            $jsonFiles = [];
            foreach ($this->moduleLangDirs as $dir) {
                $jsonFiles[] = $dir . "/{$code}.json";
            }
            $jsonFiles[] = $this->langPath . "/{$code}.json";
            $merged = [];
            $fileOf = [];
            foreach ($jsonFiles as $file) {
                if (is_file($file)) {
                    $decoded = json_decode((string) file_get_contents($file), true);
                    if (! is_array($decoded)) {
                        throw new \RuntimeException("{$file} contains an invalid JSON structure.");
                    }
                    $merged = array_merge($merged, $decoded);
                    foreach (array_keys($decoded) as $decodedKey) {
                        $fileOf[(string) $decodedKey] = $file;
                    }
                }
            }
            foreach ($merged as $key => $text) {
                $this->addValue($entries, '*', null, (string) $key, TranslationKey::SOURCE_JSON, $code, $text, $fileOf[(string) $key] ?? null);
            }

            $this->collectGroups($entries, $report, '*', $this->langPath . "/{$code}", $code);
            foreach ($this->moduleLangDirs as $namespace => $dir) {
                $this->collectGroups($entries, $report, $namespace, $dir . "/{$code}", $code);
            }
        }

        $report['skipped_languages'] = array_values(array_unique($report['skipped_languages']));

        return [$entries, $report];
    }

    private function collectGroups(array &$entries, array &$report, string $namespace, string $dir, string $code): void
    {
        foreach (glob($dir . '/*.php') ?: [] as $file) {
            $group = basename($file, '.php');
            $lines = (static fn () => require $file)();
            if (! is_array($lines)) {
                continue;
            }
            foreach (Arr::dot($lines) as $key => $text) {
                $this->addValue($entries, $namespace, $group, (string) $key, TranslationKey::SOURCE_PHP_GROUP, $code, $text, $file);
            }
        }
    }

    private function addValue(array &$entries, string $ns, ?string $group, string $key, int $source, string $code, mixed $text, ?string $file = null): void
    {
        if ($key === '' || is_array($text)) {
            return; // an empty list in a lang file ("menu_titles" => []) holds no text, so it is no key
        }
        $hash = TranslationText::keyHash($ns, $group, $key);
        $entries[$hash] ??= $this->entry($ns, $group, $key, $source);

        if (! is_string($text) || $text === '') {
            return;
        }
        if ($group === null && self::repeatsItsKey($text, $key) && ($bucket = self::keptTermBucket($code, $key)) !== 'values') {
            if ($bucket === 'key_not_english') {
                $entries[$hash]['key_not_english'][$code] = $text;
                if ($file !== null) {
                    $entries[$hash]['files'][$code] = $file;
                }
            }

            return;
        }
        $entries[$hash]['values'][$code] = $text;
        if ($file !== null) {
            $entries[$hash]['files'][$code] = $file;
        }
    }

    /** a text equal to its key says nothing - unless the key has no word to translate ("#", "{appName}"): then it is the translation */
    private static function repeatsItsKey(string $text, string $key): bool
    {
        return $text === $key && preg_match('/\p{L}/u', (string) preg_replace(self::PLACEHOLDERS, '', $key)) === 1;
    }

    /**
     * Where a file text equal to its key goes. In a translated language the file says on purpose "this stays as it is" (ID: {id}, WhatsApp):
     * that is the language's text, so it is a value - otherwise the key has no text in any language and the language never reads as complete.
     * In English it is only the key again (the key is the English text). A key that is not English (written in Arabic) is no translation of
     * anything: it stays missing and is named in the report, so the feature that wrote it sees it.
     */
    private static function keptTermBucket(string $code, string $key): string
    {
        if (TranslationText::isSourceLanguage($code)) {
            return 'kept_as_key';
        }

        return self::isEnglishKey($key) ? 'values' : 'key_not_english';
    }

    /** a key whose letters, outside its placeholders, are all Latin */
    private static function isEnglishKey(string $key): bool
    {
        return preg_match('/[^\P{L}\p{Latin}]/u', (string) preg_replace(self::PLACEHOLDERS, '', $key)) !== 1;
    }

    private function entry(string $ns, ?string $group, string $key, int $source): array
    {
        return ['ns' => $ns, 'group' => $group, 'key' => $key, 'source' => $source, 'values' => [], 'panel' => false, 'api' => false, 'bundle' => false];
    }

    private function emptyReport(): array
    {
        return [
            'keys_total' => 0, 'keys_new' => 0, 'keys_existing' => 0, 'keys_updated' => 0, 'keys_orphaned' => 0, 'retire_blocked' => null, 'keys_reactivated' => 0,
            'values_new' => 0, 'values_updated' => 0, 'values_kept' => 0, 'values_rejected' => 0, 'rejected' => [],
            'scope_panel_only' => 0, 'scope_app_only' => 0, 'scope_both' => 0, 'unclassified' => 0,
            'skipped_languages' => [], 'languages_changed' => [],
        ];
    }

    // -- writing --------------------------------------------------------------------------------------------------------

    private function write(array $entries, array $report, bool $dryRun, bool $refresh, array $orphanSources, bool $force, bool $retireBundle = false): array
    {
        $changed = [];
        $seenIds = [];
        $runStart = now();

        foreach (array_chunk($entries, self::CHUNK, true) as $chunk) {
            $hashes = array_keys($chunk);
            $existing = DB::table('translation_keys')->where('kind', TranslationKey::KIND_UI)->whereIn('key_hash', $hashes)
                ->get(['id', 'key_hash', 'scope_app', 'scope_panel', 'in_bundle', 'unclassified', 'status', 'source_text', 'source_hash'])
                ->keyBy('key_hash');

            $newRows = [];
            foreach ($chunk as $hash => $e) {
                $flags = $this->flags($e, $existing[$hash] ?? null);
                $sourceText = $e['values'][TranslationText::SOURCE_LANGUAGE] ?? ($e['group'] === null ? $e['key'] : null);
                $report['keys_total']++;
                $report[$flags['panel_only'] ? 'scope_panel_only' : ($flags['app_only'] ? 'scope_app_only' : ($flags['both'] ? 'scope_both' : 'unclassified'))]++;

                if (! isset($existing[$hash])) {
                    $report['keys_new']++;
                    $newRows[] = [
                        'kind' => TranslationKey::KIND_UI, 'source' => $e['source'],
                        'namespace' => $e['ns'] === '*' ? null : $e['ns'], 'group_name' => $e['group'],
                        'key_text' => $e['key'], 'key_hash' => $hash,
                        'scope_app' => $flags['scope_app'], 'scope_panel' => $flags['scope_panel'],
                        'in_bundle' => $e['bundle'] ? 1 : 0, 'unclassified' => $flags['unclassified'],
                        'source_text' => $sourceText, 'source_hash' => TranslationText::sourceHash($sourceText),
                        'status' => TranslationKey::STATUS_ACTIVE, 'created_at' => $runStart, 'updated_at' => $runStart,
                    ];

                    continue;
                }

                $report['keys_existing']++;
                $row = $existing[$hash];
                if ($refresh || $e['bundle']) {
                    $update = [];
                    foreach (['scope_app', 'scope_panel', 'unclassified'] as $col) {
                        if ((int) $row->{$col} !== $flags[$col]) {
                            $update[$col] = $flags[$col];
                        }
                    }
                    if ($e['bundle'] && ! $row->in_bundle) {
                        $update['in_bundle'] = 1;
                    }
                    if ((int) $row->status === TranslationKey::STATUS_ORPHAN) {
                        $update['status'] = TranslationKey::STATUS_ACTIVE;
                        $report['keys_reactivated']++;
                    }
                    if ($refresh && $sourceText !== null && $row->source_hash !== TranslationText::sourceHash($sourceText)) {
                        $update['source_text'] = $sourceText;
                        $update['source_hash'] = TranslationText::sourceHash($sourceText);
                    }
                    if ($update !== []) {
                        $report['keys_updated']++;
                        if (! $dryRun) {
                            DB::table('translation_keys')->where('id', $row->id)->update($update + ['updated_at' => $runStart]);
                        }
                    }
                }
            }

            if (! $dryRun && $newRows !== []) {
                DB::table('translation_keys')->insertOrIgnore($newRows);
            }

            $ids = $dryRun ? $existing->pluck('id', 'key_hash')->all()
                : DB::table('translation_keys')->where('kind', TranslationKey::KIND_UI)->whereIn('key_hash', $hashes)->pluck('id', 'key_hash')->all();
            foreach ($ids as $id) {
                $seenIds[] = $id;
            }

            $this->writeValues($chunk, $ids, $existing, $dryRun, $refresh, $report, $changed, $runStart);
        }

        if ($refresh && $orphanSources !== []) {
            [$report['keys_orphaned'], $report['retire_blocked'], $retiredIn] = $this->retire($seenIds, $orphanSources, $dryRun, $runStart, $force, $retireBundle);
            // a retired key leaves the bundle of every language that had a text for it: that is a change too (the app drops it on its next delta)
            foreach ($retiredIn as $code) {
                $changed[$code] = true;
            }
        }

        $report['languages_changed'] = array_keys($changed);
        if (! $dryRun) {
            foreach ($report['languages_changed'] as $code) {
                TranslationBundle::publish($code);
            }
        }

        return $report;
    }

    /**
     * A refused text is never dropped in silence: the log and the report both name the feature, the language, the key and the rule it broke,
     * because otherwise the key stays without its translation and the user reads the English text.
     *
     * @param array<string, mixed> $report
     * @param array<string, mixed> $e
     */
    private function noteRejected(array &$report, array $e, string $code, string $sourceText, string $text, ?array $reasons = null): void
    {
        $file = (string) ($e['files'][$code] ?? '');
        $feature = preg_match('~[/\\\\]Modules[/\\\\]([^/\\\\]+)[/\\\\]~', $file, $m) === 1 ? $m[1] : 'base';
        $reasons ??= TranslationGuard::violations($sourceText, $text, null, false);
        $key = (! in_array($e['ns'], ['*', TranslationText::APP_NAMESPACE], true) ? $e['ns'] . '::' : '') . ($e['group'] !== null ? $e['group'] . '.' : '') . $e['key'];
        $report['rejected'][] = ['feature' => $feature, 'language' => $code, 'key' => $key, 'reasons' => $reasons];
        Log::warning('i18n.value_rejected', ['feature' => $feature, 'language' => $code, 'key' => $key, 'reasons' => $reasons]);
    }

    /** @return array{scope_app:int, scope_panel:int, unclassified:int, panel_only:bool, app_only:bool, both:bool} */
    private function flags(array $e, ?object $existing): array
    {
        if ($e['bundle']) {
            return ['scope_app' => 1, 'scope_panel' => $existing ? (int) $existing->scope_panel : 0, 'unclassified' => 0, 'panel_only' => false, 'app_only' => true, 'both' => false];
        }

        $inBundle = $existing && $existing->in_bundle;
        $unclassified = ! $e['panel'] && ! $e['api'] && ! $inBundle;

        return [
            'scope_app' => ($e['api'] || $inBundle) ? 1 : 0,
            'scope_panel' => ($e['panel'] || $unclassified) ? 1 : 0,
            'unclassified' => $unclassified ? 1 : 0,
            'panel_only' => ($e['panel'] && ! $e['api']),
            'app_only' => ($e['api'] && ! $e['panel']),
            'both' => ($e['panel'] && $e['api']),
        ];
    }

    private function writeValues(array $chunk, array $ids, $existingKeys, bool $dryRun, bool $refresh, array &$report, array &$changed, $now): void
    {
        $have = [];
        if ($ids !== []) {
            foreach (DB::table('translation_values')->whereIn('key_id', array_values($ids))->get(['id', 'key_id', 'language_code', 'text', 'origin']) as $v) {
                $have[$v->key_id . '|' . $v->language_code] = $v;
            }
        }

        $insert = [];
        foreach ($chunk as $hash => $e) {
            $keyId = $ids[$hash] ?? null;
            $sourceHash = TranslationText::sourceHash($e['values'][TranslationText::SOURCE_LANGUAGE] ?? ($e['group'] === null ? $e['key'] : null));

            $sourceText = $e['values'][TranslationText::SOURCE_LANGUAGE] ?? ($e['group'] === null ? $e['key'] : '');

            foreach ($e['values'] as $code => $text) {
                // P1: a file's text is held to the same rule as anyone's - what it can do is a subset of what its source can do
                if ($code !== TranslationText::SOURCE_LANGUAGE && TranslationGuard::violations($sourceText, $text, null, false) !== []) {
                    $report['values_rejected']++;
                    $this->noteRejected($report, $e, (string) $code, $sourceText, $text);

                    continue;
                }

                $current = $keyId !== null ? ($have[$keyId . '|' . $code] ?? null) : null;

                if ($current === null) {
                    $report['values_new']++;
                    $changed[$code] = true;
                    $insert[] = [
                        'key_id' => $keyId, 'language_code' => $code, 'text' => $text, 'origin' => TranslationValue::ORIGIN_FILE,
                        'source_hash' => $sourceHash, 'created_at' => $now, 'updated_at' => $now,
                    ];
                } elseif ($refresh && (int) $current->origin === TranslationValue::ORIGIN_FILE && $current->text !== $text) {
                    $report['values_updated']++;
                    $changed[$code] = true;
                    if (! $dryRun) {
                        DB::table('translation_values')->where('id', $current->id)->update(['text' => $text, 'source_hash' => $sourceHash, 'updated_at' => $now]);
                    }
                } else {
                    $report['values_kept']++;
                }
            }

            // a key written in another language than English: its text equal to the key translates nothing, so the language still lacks it
            foreach ($e['key_not_english'] ?? [] as $code => $text) {
                $report['values_rejected']++;
                $this->noteRejected($report, $e, (string) $code, $sourceText, $text, ['key_not_english']);
            }

            // an English file that now repeats its key replaces the older English text that came from a file; the key itself is the English, so it is no value for a new row
            foreach ($refresh ? array_diff_key($e['kept_as_key'] ?? [], $e['values']) : [] as $code => $text) {
                $current = $keyId !== null ? ($have[$keyId . '|' . $code] ?? null) : null;
                if ($current !== null && (int) $current->origin === TranslationValue::ORIGIN_FILE && $current->text !== $text) {
                    $report['values_updated']++;
                    $changed[$code] = true;
                    if (! $dryRun) {
                        DB::table('translation_values')->where('id', $current->id)->update(['text' => $text, 'source_hash' => $sourceHash, 'updated_at' => $now]);
                    }
                }
            }
        }

        if (! $dryRun) {
            foreach (array_chunk(array_filter($insert, fn ($r) => $r['key_id'] !== null), self::CHUNK) as $rows) {
                DB::table('translation_values')->insertOrIgnore($rows);
            }
        }
    }

    /**
     * Keys that left the code: status orphan, kept (with their values) and not counted as missing - but an orphan key is also out
     * of every bundle, so a sync that read an empty or truncated lang directory must not be allowed to retire the world. It refuses
     * (and says so) when nothing was found at all, or when it would retire more than a fifth of the active keys, unless forced.
     *
     * @return array{0: int, 1: ?array{would_retire: int, active: int}, 2: list<string>} retired count, why it was refused if it was, and the languages that had a text for a retired key
     */
    private function retire(array $seenIds, array $sources, bool $dryRun, $now, bool $force, bool $bundle = false): array
    {
        $seen = array_flip($seenIds);
        $gone = [];
        $active = 0;

        DB::table('translation_keys')
            ->where('kind', TranslationKey::KIND_UI)->whereIn('source', $sources)->where('in_bundle', $bundle ? 1 : 0)->where('status', TranslationKey::STATUS_ACTIVE)
            ->select('id')->orderBy('id')
            ->chunkById(2000, function ($rows) use ($seen, &$gone, &$active) {
                foreach ($rows as $row) {
                    $active++;
                    if (! isset($seen[$row->id])) {
                        $gone[] = $row->id;
                    }
                }
            });

        if (! $force && $gone !== [] && count($gone) * 5 > $active) {
            return [0, ['would_retire' => count($gone), 'active' => $active], []];
        }

        if (! $dryRun) {
            foreach (array_chunk($gone, 2000) as $ids) {
                DB::table('translation_keys')->whereIn('id', $ids)->update(['status' => TranslationKey::STATUS_ORPHAN, 'updated_at' => $now]);
            }
        }

        $languages = [];
        foreach (array_chunk($gone, 2000) as $ids) {
            foreach (DB::table('translation_values')->whereIn('key_id', $ids)->distinct()->pluck('language_code') as $code) {
                $languages[(string) $code] = true;
            }
        }

        return [count($gone), null, array_keys($languages)];
    }
}

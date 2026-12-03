<?php

declare(strict_types=1);

namespace App\Features;

use App\Models\I18n\TranslationKey;
use App\Models\Language;
use App\Support\I18n\TranslationText;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * The translation keys an enabled feature ships (Resources/i18n/app and Resources/lang) against the registered ones (translation_keys):
 * what is missing is what the languages screen and the app bundle do not count, so the percentage it shows is not true for it.
 */
final class FeatureTextsCheck
{
    public function __construct(private readonly string $modulesPath, private readonly string $statusesFile)
    {
    }

    /**
     * @return array<string,array{shipped:int,missing:list<string>}> by feature slug (only the enabled ones, narrowed to $wanted when given)
     */
    public function run(?string $wanted = null): array
    {
        $enabled = (new ModuleStatuses($this->statusesFile, $this->modulesPath))->all();
        $codes = Language::query()->pluck('code')->all();
        $out = [];
        foreach (glob($this->modulesPath . '/*/feature.json') ?: [] as $manifestFile) {
            $dir = dirname($manifestFile);
            $module = basename($dir);
            $manifest = json_decode((string) file_get_contents($manifestFile), true);
            $slug = is_array($manifest) && is_string($manifest['slug'] ?? null) ? $manifest['slug'] : strtolower($module);
            if (($enabled[$module] ?? false) !== true) {
                continue;
            }
            if ($wanted !== null && strcasecmp($wanted, $slug) !== 0 && strcasecmp($wanted, $module) !== 0) {
                continue;
            }
            $hashes = $this->hashes($dir, strtolower($module), $codes);
            $present = $hashes === [] ? [] : $this->registered(array_keys($hashes));
            $out[$slug] = [
                'shipped' => count($hashes),
                'missing' => array_values(array_diff_key($hashes, array_flip($present))),
            ];
        }
        ksort($out);

        return $out;
    }

    /** @param list<string> $codes @return array<string,string> key_hash => the key as a person reads it */
    private function hashes(string $dir, string $namespace, array $codes): array
    {
        $found = [];
        foreach (glob($dir . '/Resources/i18n/app/*.json') ?: [] as $file) {
            if (in_array(basename($file, '.json'), ['keys', 'manifest'], true) || ! in_array(basename($file, '.json'), $codes, true)) {
                continue;
            }
            foreach (array_keys((array) json_decode((string) file_get_contents($file), true)) as $key) {
                if ((string) $key !== '') {
                    $found[TranslationText::keyHash(TranslationText::APP_NAMESPACE, null, (string) $key)] = 'app: ' . $key;
                }
            }
        }
        foreach ($codes as $code) {
            $json = $dir . "/Resources/lang/{$code}.json";
            if (is_file($json)) {
                foreach (array_keys((array) json_decode((string) file_get_contents($json), true)) as $key) {
                    if ((string) $key !== '') {
                        $found[TranslationText::keyHash('*', null, (string) $key)] = 'lang: ' . $key;
                    }
                }
            }
            foreach (glob($dir . "/Resources/lang/{$code}/*.php") ?: [] as $file) {
                $group = basename($file, '.php');
                $lines = (static fn () => require $file)();
                foreach (is_array($lines) ? Arr::dot($lines) : [] as $key => $text) {
                    if ((string) $key !== '' && ! is_array($text)) {
                        $found[TranslationText::keyHash($namespace, $group, (string) $key)] = "lang: {$namespace}::{$group}.{$key}";
                    }
                }
            }
        }

        return $found;
    }

    /** @param list<string> $hashes @return list<string> */
    private function registered(array $hashes): array
    {
        $present = [];
        foreach (array_chunk($hashes, 500) as $chunk) {
            array_push($present, ...DB::table('translation_keys')->where('kind', TranslationKey::KIND_UI)->whereIn('key_hash', $chunk)->pluck('key_hash')->all());
        }

        return $present;
    }
}

<?php

namespace App\Console\Commands;

use App\Support\I18n\TranslationText;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * The app's code asks for texts by key (the English source text); the server is the only place those texts live. This compares the
 * keys the app uses (a JSON list the app's own tool exports: `{"version":1,"keys":[...]}` or a bare list) with the keys the server
 * holds for the app, and prints what the server lacks. With --lang it also lists the keys that language has no text for.
 */
class I18nCheckAppKeysCommand extends Command
{
    protected $signature = 'i18n:check-app-keys {keys : JSON file of the keys the app code uses} {--lang=* : also list the keys with no text in this language} {--ignore=* : keys to leave out (not texts)}';

    protected $description = 'List the app keys the server has no text entry for';

    public function handle(): int
    {
        $file = (string) $this->argument('keys');
        if (! is_file($file)) {
            $this->error("Not a file: {$file}");

            return self::FAILURE;
        }
        $used = json_decode((string) file_get_contents($file), true);
        if (is_array($used) && ! array_is_list($used) && is_array($used['keys'] ?? null)) {
            $used = $used['keys'];
        }
        if (! is_array($used) || ! array_is_list($used)) {
            $this->error('The file must be a JSON list of keys, or {"version":1,"keys":[...]}.');

            return self::FAILURE;
        }
        $used = array_values(array_diff(array_unique(array_filter($used, 'is_string')), (array) $this->option('ignore')));

        $server = DB::table('translation_keys')
            ->where('kind', 1)->where('status', 1)->where('in_bundle', 1)->where('namespace', TranslationText::APP_NAMESPACE)
            ->pluck('id', 'key_text')->all();

        $missing = array_values(array_filter($used, static fn (string $k) => ! isset($server[$k])));
        sort($missing);
        $unused = array_values(array_diff(array_keys($server), $used));
        sort($unused);

        $this->line(sprintf('app uses %d keys, server holds %d: %d missing on the server, %d on the server that the app does not use', count($used), count($server), count($missing), count($unused)));
        foreach ($missing as $k) {
            $this->line('  MISSING  ' . $k);
        }
        $bad = $missing !== [];

        foreach ((array) $this->option('lang') as $lang) {
            $has = DB::table('translation_values')->where('language_code', $lang)->where('text', '!=', '')->where('quarantined', 0)
                ->whereIn('key_id', array_values($server))->pluck('key_id')->flip()->all();
            // a text the shipped file writes as equal to its key (a brand token, an id pattern) is meant to stay: the bundle omits it and the app shows the key
            $shipped = is_file($f = database_path("i18n/app/{$lang}.json")) ? (array) json_decode((string) file_get_contents($f), true) : [];
            $none = array_values(array_filter($used, static fn (string $k) => isset($server[$k]) && ! isset($has[$server[$k]]) && ($shipped[$k] ?? null) !== $k));
            sort($none);
            $this->line(sprintf('%s: %d used keys have no text', $lang, count($none)));
            foreach ($none as $k) {
                $this->line("  NO TEXT [{$lang}]  " . $k);
            }
            $bad = $bad || $none !== [];
        }
        if ($this->option('verbose')) {
            foreach ($unused as $k) {
                $this->line('  UNUSED   ' . $k);
            }
        }

        return $bad ? self::FAILURE : self::SUCCESS;
    }
}

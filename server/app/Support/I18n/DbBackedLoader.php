<?php

namespace App\Support\I18n;

use App\Models\I18n\TranslationVersion;
use App\Models\Language;
use App\Support\FailureForLog;
use Illuminate\Contracts\Translation\Loader;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;

/**
 * I18N-2: wraps the file loader. The files stay the baseline; what the database holds for the language is laid over them
 * (the database wins). __() and trans_choice() are untouched - both reach this through Translator::load().
 *
 * Anything that goes wrong reading the database (no table yet on a cold boot or an image build, cache down) leaves the file
 * result as it was: a translation lookup must never be what breaks the application.
 */
class DbBackedLoader implements Loader
{
    /** one line per worker process, not one per lookup */
    private static bool $warned = false;

    /** @var array<string, array{sig: string, data: array}> locale => the bundle this worker holds */
    private array $held = [];

    private ?NamespaceAliases $aliases = null;

    /** @var (\Closure(): void)|null told when a source of lines is added, so what the translator already loaded is not kept without it */
    private ?\Closure $onSourceAdded = null;

    public function __construct(private readonly Loader $files)
    {
    }

    public function whenSourceAdded(\Closure $callback): void
    {
        $this->onSourceAdded = $callback;
    }

    public function load($locale, $group, $namespace = null)
    {
        $lines = $this->files->load($locale, $group, $namespace);

        $bundle = $this->bundleFor((string) $locale);
        // the database holds a module's texts under its folder's name; the code asks by the name its provider registered (see NamespaceAliases).
        // Both slots are read, the exact name last: a text somebody wrote under the name the code uses is the most specific.
        $canonical = $this->aliases()->canonical($namespace);
        $overlay = $bundle[TranslationBundle::slot($canonical, (string) $group)] ?? [];
        if ($canonical !== $namespace) {
            $overlay = array_replace($overlay, $bundle[TranslationBundle::slot($namespace, (string) $group)] ?? []);
        }
        if ($overlay === []) {
            return $lines;
        }

        if ($group === '*' && $namespace === '*') {
            return array_replace($lines, $overlay);
        }

        foreach ($overlay as $dotted => $text) {
            Arr::set($lines, $dotted, $text);
        }

        return $lines;
    }

    private function aliases(): NamespaceAliases
    {
        return $this->aliases ??= new NamespaceAliases($this->files->namespaces());
    }

    /** @return array<string, array<string, string>> */
    private function bundleFor(string $locale): array
    {
        try {
            // only a language that is a live row in the table (so a valid code) is ever looked up
            if (! isset(Language::registry()[$locale])) {
                return [];
            }

            $signature = TranslationVersion::signature($locale);
            if (! isset($this->held[$locale]) || $this->held[$locale]['sig'] !== $signature) {
                $this->held[$locale] = ['sig' => $signature, 'data' => $this->fetch($locale)];
            }

            return $this->held[$locale]['data'];
        } catch (\Throwable $e) {
            // the file answer stands, but a worker silently serving files while the database is unreachable is something to know about
            if (! self::$warned) {
                self::$warned = true;
                Log::error('i18n: translation database layer unavailable, serving language files only', ['locale' => $locale] + FailureForLog::of($e));
            }

            return [];
        }
    }

    /** @return array<string, array<string, string>> the seam the tests use to make the database fail */
    protected function fetch(string $locale): array
    {
        return TranslationBundle::runtime($locale);
    }

    /** True when a language this worker has already loaded has a newer version than the one it holds. */
    public function holdsStaleBundle(): bool
    {
        foreach ($this->held as $locale => $held) {
            try {
                if (TranslationVersion::signature($locale) !== $held['sig']) {
                    return true;
                }
            } catch (\Throwable) {
                return false;
            }
        }

        return false;
    }

    public function forgetHeld(): void
    {
        $this->held = [];
    }

    public function addNamespace($namespace, $hint)
    {
        $this->files->addNamespace($namespace, $hint);
        $this->aliases = null;
        $this->sourceAdded();
    }

    public function addJsonPath($path)
    {
        $this->files->addJsonPath($path);
        $this->sourceAdded();
    }

    public function namespaces()
    {
        return $this->files->namespaces();
    }

    /** A provider that looked a text up before a feature's path was added left the translator holding the language without that feature's lines. */
    private function sourceAdded(): void
    {
        if ($this->onSourceAdded !== null) {
            ($this->onSourceAdded)();
        }
    }
}

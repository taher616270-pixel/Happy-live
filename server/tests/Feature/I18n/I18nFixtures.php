<?php

namespace Tests\Feature\I18n;

use App\Models\Language;
use App\Support\I18n\TranslationImporter;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** I18N-2 test helpers: a throw-away lang directory, a module directory, a code tree to classify, and a known languages table. */
trait I18nFixtures
{
    protected string $root;

    protected function setUpI18n(array $languages = [['en', 1, 1], ['ar', 1, 0]]): void
    {
        Cache::flush();
        DB::table('languages')->delete();
        foreach ($languages as [$code, $enabled, $default]) {
            DB::table('languages')->insert([
                'code' => $code, 'name' => $code, 'native_name' => $code, 'direction' => 'LTR',
                'is_enabled' => $enabled, 'is_default' => $default, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        Language::flushRegistry();

        $this->root = sys_get_temp_dir() . '/i18n_' . bin2hex(random_bytes(6));
        mkdir($this->root . '/lang/en', 0777, true);
        mkdir($this->root . '/lang/ar', 0777, true);
        mkdir($this->root . '/module/en', 0777, true);
        mkdir($this->root . '/code/app/Admin', 0777, true);
        mkdir($this->root . '/code/app/Api', 0777, true);
        mkdir($this->root . '/code/resources/views', 0777, true);
    }

    protected function tearDownI18n(): void
    {
        Cache::flush();
        if (isset($this->root) && is_dir($this->root)) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->root, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
            foreach ($it as $f) {
                $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
            }
            rmdir($this->root);
        }
    }

    protected function langJson(string $code, array $map): void
    {
        file_put_contents("{$this->root}/lang/{$code}.json", json_encode($map, JSON_UNESCAPED_UNICODE));
    }

    protected function group(string $code, string $group, array $lines, ?string $dir = null): void
    {
        $dir ??= "{$this->root}/lang/{$code}";
        if (! is_dir($dir)) {
            mkdir($dir, 0777, true);
        }
        file_put_contents("{$dir}/{$group}.php", '<?php return ' . var_export($lines, true) . ';');
    }

    protected function code(string $relative, string $source): void
    {
        file_put_contents("{$this->root}/code/{$relative}", $source);
    }

    protected function importer(): TranslationImporter
    {
        return new TranslationImporter("{$this->root}/lang", ['modns' => "{$this->root}/module"], ["{$this->root}/code"], "{$this->root}/code");
    }
}

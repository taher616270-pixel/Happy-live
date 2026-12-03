<?php

declare(strict_types=1);

namespace App\Features;

/**
 * modules_statuses.json is the switch file of THIS install: it is not shipped, the first feature:install writes it. A missing file
 * means every module off (a base alone); an empty or corrupt one is a loud failure, never "{}" (it would disable every module).
 */
final class ModuleStatuses
{
    public function __construct(private readonly string $file, private readonly ?string $modulesPath = null)
    {
    }

    /** @return array<string,bool> every module folder on disk, all off */
    public static function allOff(string $modulesPath): array
    {
        $map = [];
        foreach (glob($modulesPath . '/*/module.json') ?: [] as $manifest) {
            $map[basename(dirname($manifest))] = false;
        }
        ksort($map);

        return $map;
    }

    /** @return array<string,bool> */
    public function all(): array
    {
        if (! is_file($this->file)) {
            return self::allOff($this->modulesPath ?? base_path('Modules'));
        }
        $raw = is_file($this->file) ? file_get_contents($this->file) : false;
        $map = is_string($raw) && trim($raw) !== '' ? json_decode($raw, true) : null;
        if (! is_array($map) || ($map === [] && trim((string) $raw) !== '{}')) {
            throw new FeatureInstallRefused("{$this->file} is missing, empty or not valid JSON: refusing to touch it (a blank file would disable every module).");
        }

        return $map;
    }

    /** writes an explicit false for the module (also when the file has no key for it yet): a verifier that reads the file sees OFF, not an absent key */
    public function switchOff(string $module): void
    {
        $map = $this->all();
        if (($map[$module] ?? null) === false) {
            return;
        }
        $map[$module] = false;
        $this->write($map);
    }

    public function disable(string $module): void
    {
        $map = $this->all();
        if (! array_key_exists($module, $map) || $map[$module] === false) {
            return;
        }
        $map[$module] = false;
        $this->write($map);
    }

    /** @param array<string,bool> $map */
    private function write(array $map): void
    {
        $tmp = $this->file . '.' . bin2hex(random_bytes(4)) . '.tmp';
        file_put_contents($tmp, json_encode($map, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);
        if (! @rename($tmp, $this->file)) {
            @unlink($this->file);
            rename($tmp, $this->file);
        }
        self::forgetCaches();
    }

    /**
     * The module loader keeps the switches (and the module list) in the application cache for a minute. A switch written by
     * feature:install / feature:remove must be seen by the very next boot, not a minute later: forget both entries by the
     * names config/modules.php gives them (the deploy script forgets the same two).
     */
    public static function forgetCaches(): void
    {
        $container = \Illuminate\Container\Container::getInstance();
        if (! $container->bound('config') || ! $container->bound('cache')) {
            return;   // no application (a plain unit test): there is no cache to forget
        }

        foreach ([config('modules.activators.file.cache-key'), config('modules.cache.key')] as $key) {
            if (is_string($key) && $key !== '') {
                \Illuminate\Support\Facades\Cache::forget($key);
            }
        }
    }
}

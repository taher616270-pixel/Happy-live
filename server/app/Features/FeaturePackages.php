<?php

declare(strict_types=1);

namespace App\Features;

/**
 * The composer packages a feature asks for (`Modules/<Dir>/composer.json` `require`), checked against the two places that decide
 * whether they exist at run time: `composer.lock` (what a build installs) and the installed packages (`vendor`).
 *
 * The root composer.json merges Modules/* /composer.json (wikimedia/composer-merge-plugin), so a module that is on disk but whose
 * packages are not in the lock is a runtime "Class not found". This is the one check for it: the contract item `packages`, the
 * feature:install plan and tools/feature-packages.php (the image build) all call it. Files only; no Laravel needed.
 */
final class FeaturePackages
{
    /** platform requirements are not packages */
    private const PLATFORM = '/^(php(-64bit|-ipv6|-zts|-debug)?|hhvm|ext-[a-z0-9_.-]+|lib-[a-z0-9_.-]+|composer(-plugin-api|-runtime-api)?)$/i';

    /**
     * @return list<array{package:string,constraint:string,line:int}> what the module's composer.json requires (none when it has no composer.json)
     */
    public static function required(string $moduleDir): array
    {
        $file = $moduleDir . '/composer.json';
        $raw = is_file($file) ? (string) file_get_contents($file) : '';
        $json = json_decode($raw, true);
        $out = [];
        foreach (is_array($json) && is_array($json['require'] ?? null) ? $json['require'] : [] as $package => $constraint) {
            if (! is_string($package) || preg_match(self::PLATFORM, $package) === 1) {
                continue;
            }
            $out[] = ['package' => $package, 'constraint' => is_string($constraint) ? $constraint : '*', 'line' => self::lineOf($raw, $package)];
        }

        return $out;
    }

    /** @return array<string,string>|null package => locked version; null when the lock cannot be read */
    public static function locked(string $lockFile): ?array
    {
        $json = is_file($lockFile) ? json_decode((string) file_get_contents($lockFile), true) : null;
        if (! is_array($json) || ! is_array($json['packages'] ?? null)) {
            return null;
        }
        $out = [];
        foreach ($json['packages'] as $p) {
            if (is_array($p) && is_string($p['name'] ?? null)) {
                $out[strtolower($p['name'])] = (string) ($p['version'] ?? '');
            }
        }

        return $out;
    }

    /**
     * What the module asks for that composer.lock does not list.
     *
     * @return list<array{package:string,constraint:string,line:int}>
     */
    public static function missingFromLock(string $moduleDir, string $lockFile): array
    {
        $locked = self::locked($lockFile);
        if ($locked === null) {
            return [];
        }

        return array_values(array_filter(self::required($moduleDir), static fn (array $r) => ! isset($locked[strtolower($r['package'])])));
    }

    /**
     * Every package the modules of a tree ask for that its composer.lock does not list, once each (a tree that gained a module after its lock was made).
     *
     * @return list<string>
     */
    public static function missingFromLockInTree(string $root): array
    {
        $out = [];
        foreach (glob($root . '/Modules/*/composer.json') ?: [] as $file) {
            foreach (self::missingFromLock(dirname($file), $root . '/composer.lock') as $r) {
                $out[strtolower($r['package'])] = true;
            }
        }

        return array_keys($out);
    }

    /**
     * What the module asks for that is in the lock but not installed in this vendor (the lock was updated, `composer install` was not run).
     *
     * @param callable(string):bool|null $installed test seam; defaults to Composer's own registry of the running vendor
     * @return list<array{package:string,constraint:string,line:int}>
     */
    public static function missingFromVendor(string $moduleDir, ?callable $installed = null): array
    {
        $installed ??= static fn (string $p): bool => class_exists(\Composer\InstalledVersions::class) && \Composer\InstalledVersions::isInstalled($p);

        return array_values(array_filter(self::required($moduleDir), static fn (array $r) => ! $installed($r['package'])));
    }

    /** the sentence for a package the lock does not list: file, line and the one command that fixes it */
    public static function lockMessage(string $package, string $constraint): string
    {
        return self::t('The composer package :package (:constraint) is not in composer.lock. Run "composer update :package --no-scripts" and commit composer.lock.', $package, $constraint);
    }

    /** the sentence for a package the lock lists but vendor does not have */
    public static function vendorMessage(string $package, string $constraint): string
    {
        return self::t('The composer package :package (:constraint) is not installed in vendor. Run "composer install --no-scripts" and restart the workers.', $package, $constraint);
    }

    private static function t(string $text, string $package, string $constraint): string
    {
        $replace = ['package' => $package, 'constraint' => $constraint];

        return function_exists('__') && function_exists('app') && self::booted() ? __($text, $replace) : strtr($text, [':package' => $package, ':constraint' => $constraint]);
    }

    private static function booted(): bool
    {
        try {
            return app()->bound('translator');
        } catch (\Throwable) {
            return false;
        }
    }

    private static function lineOf(string $raw, string $package): int
    {
        $pos = strpos($raw, '"' . $package . '"');
        if ($pos === false) {
            // a file written by json_encode escapes the slash
            $pos = strpos($raw, '"' . str_replace('/', '\/', $package) . '"');
        }

        return $pos === false ? 0 : substr_count($raw, "\n", 0, $pos) + 1;
    }
}

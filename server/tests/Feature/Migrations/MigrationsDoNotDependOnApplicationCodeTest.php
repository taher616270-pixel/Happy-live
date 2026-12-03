<?php

namespace Tests\Feature\Migrations;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

/**
 * A migration must run with nothing but the database.
 *
 * deploy-client.sh ships migrations on their own first (--migrate-first), so
 * the schema is ready before the code that needs it arrives. A migration that
 * reaches into app/ or Modules/ then runs against the OLD code still in the
 * container.
 *
 * That is not theoretical: 2026_09_01_020000 read AllGame::TYPE_UTD_GAMES_LEGACY,
 * and on a client it died with "Undefined constant" mid-release (2026-09-07).
 * The runner stopped before the restart and took its backups, so nothing was
 * lost - but a client release stopped dead on a constant.
 *
 * The values a migration writes are history. Write them out.
 */
class MigrationsDoNotDependOnApplicationCodeTest extends TestCase
{
    /**
     * Migrations that already carry this dependency, the day the guard was
     * written (2026-09-07).
     *
     * They are not forgiven - they are counted. The list may only ever get
     * SHORTER: the ratchet test fails if it grows. Landing a red guard on
     * fourteen files would have meant deleting the guard within the day;
     * landing a ratchet stops the fifteenth.
     *
     * Most are seeders in disguise - they add a permission gate or a menu page
     * through App\Models\Admin - so they are also the ones that quietly do
     * nothing when --migrate-first ships migrations on their own.
     */
    private const KNOWN = [
        // The other 13 that carried an App\ dependency on 2026-09-07 have all
        // been fixed (#208/#56, 2026-09-29): the ones whose only reach was
        // App\Models\Admin::flushAllCachedPermissions() now inline the same
        // three Cache calls the trait made; the two Setting::firstOrCreate()
        // seeds now write via DB::table() (the model's saving() guard is an
        // Eloquent event DB::table() never fires, so withGuardedKeyWrite() was
        // never actually needed once the write bypasses Eloquent) and forget
        // the same cache slot by hand; enable_urdu_language inlines
        // Language::flushRegistry(); resequence_target_levels_by_diamonds was
        // already pure query-builder SQL from the 2026-09-23 #154 review.
        //
        // The last one (seed_resource_write_permission_gates) went with the base migration history: a new
        // database is built from database/schema, and ResourceWriteGateSeeder plants those gates.
    ];

    /**
     * Same ratchet, for the module migrations the glob never used to look at.
     * `php artisan migrate` runs these too (each module registers its own
     * Database/Migrations path), so --migrate-first executes them against the
     * old container exactly like database/migrations.
     *
     * Keyed by repo-relative path: two modules may ship the same file name.
     */
    /**
     * Empty since #208/#56 (2026-09-29): the one entry
     * (Modules/Payment/.../2023_08_03_151724_create_user_payments_table.php)
     * reached Modules\PaymentGateways\Enums\UserPaymentStatus::INITIAL only to set a
     * column default — 'initial' is inlined instead.
     */
    private const KNOWN_MODULES = [];

    /**
     * Its own baseline, for the rule this guard did not use to have at all:
     * a migration that calls a SEEDER class. Widening a guard cannot be paid
     * for out of the App\ ratchet above - that one still only shrinks.
     *
     * Both entries reach a class under database/seeders, which --migrate-first
     * does not ship (deploy-client.sh:22 - the payload is database/migrations
     * and nothing else), so on a migrate-first run they hit whatever seeder
     * version the OLD image happens to carry, or nothing at all.
     */
    private const KNOWN_SEEDERS = [];

    /**
     * Namespaces that ship as CODE, separately from database/migrations.
     *
     * Database\Seeders is one of them: --migrate-first ships
     * `database/migrations/` ONLY (deploy-client.sh:22 and :75-76), so a
     * migration that calls a seeder class is reaching for a file the
     * migrate-first payload never carried - the App\ case with another prefix.
     *
     * @return array<int,string>
     */
    private function applicationPrefixes(): array
    {
        $sep = chr(92);

        return ['App' . $sep, 'Modules' . $sep, 'Database' . $sep . 'Seeders' . $sep];
    }

    public function test_no_migration_imports_or_names_application_code(): void
    {
        $offenders = [];

        foreach ($this->migrationFiles() as $key => $file) {
            // The namespace DECLARATION of a module migration is not a
            // dependency on anything - drop it before matching.
            $code = preg_replace('/^\s*namespace\s+[A-Za-z0-9_\x5c]+\s*;/m', '', $this->codeOf($file));
            // the modules package is a vendor package (Nwidart's Facades\Module), not the application's Modules namespace
            $code = str_replace('Nwidart' . chr(92) . 'Modules' . chr(92), 'Nwidart' . chr(92) . 'Vendor' . chr(92), $code);

            foreach ($this->applicationPrefixes() as $ns) {
                // `use App\Models\X;`
                if (preg_match('/^\s*use\s+' . preg_quote($ns, '/') . '[A-Za-z0-9_\x5c]+/m', $code, $m)) {
                    $offenders[$key][] = trim($m[0]);
                }

                // Any fully-qualified mention without the import. NOT anchored on
                // `::`: the old guard only saw static calls, so
                // `(new \Database\Seeders\CatalogAssetFixSeeder)->run()` - an
                // instance call, a whole seeder - read as clean.
                if (preg_match('/\x5c?' . preg_quote($ns, '/') . '[A-Za-z0-9_\x5c]+/', $code, $m)) {
                    $offenders[$key][] = trim($m[0]);
                }
            }
        }

        $this->assertNoNewOffenders($offenders,
            'ميجريشن جديد بيعتمد على كود التطبيق — و`--migrate-first` بيشحن الميجريشنز لوحدها');
    }

    /**
     * The hole the namespace regexes cannot see: a BARE `Foo::`.
     *
     * PHP resolves an unimported bare name in the GLOBAL namespace, which in a
     * Laravel app means config/app.php 'aliases'. `Notification::where(...)` in
     * a migration read as "the model" and resolved to the facade alias
     * (config/app.php:264): the call landed on MailChannel::where() and the
     * migration exploded - with this guard green, because the source never
     * spells "App\" anywhere. The same trap is one keystroke away for Config,
     * Setting, Target, Admin and Permission: each is BOTH an app class and a
     * framework name.
     *
     * So a bare name is allowed only when it cannot mean app code.
     */
    public function test_no_migration_names_a_class_php_resolves_in_the_global_namespace(): void
    {
        $appShortNames = $this->applicationShortNames();
        $aliases = array_keys((array) config('app.aliases', []));
        $offenders = [];

        foreach ($this->migrationFiles() as $key => $file) {
            $code = $this->codeOf($file);
            $imported = $this->importedNames($code);

            preg_match_all('/(?<![\x5c$>a-zA-Z0-9_])([A-Z][A-Za-z0-9_]*)\s*::/', $code, $m);

            foreach (array_unique($m[1]) as $name) {
                // An explicit `use ...;` says which class this is, and the
                // namespace test above judges it. This test reads only the
                // names PHP has to guess.
                if (isset($imported[$name])) {
                    continue;
                }

                if (isset($appShortNames[$name])) {
                    $offenders[$key][] = $name . ':: — اسم مجرّد وفيه كلاس تطبيق بنفس الاسم ('
                        . $appShortNames[$name] . ') و PHP بيحلّه على '
                        . (in_array($name, $aliases, true) ? 'الـalias في config/app.php' : 'النطاق العام')
                        . ' مش على الموديل';
                    continue;
                }

                if (in_array($name, $aliases, true) || class_exists($name)) {
                    continue;
                }

                $offenders[$key][] = $name . ':: — اسم مجرّد بلا import ولا alias، هيقع وقت التشغيل';
            }
        }

        $this->assertNoNewOffenders($offenders,
            'ميجريشن بينادي اسم كلاس مجرّد — بيتحلّ على config/app.php مش على اللي إنت قاصده');
    }

    /** The lists only shrink. Without this, "add it to KNOWN" becomes the fix. */
    public function test_the_known_list_never_grows(): void
    {
        $this->assertLessThanOrEqual(0, count(self::KNOWN),
            'قائمة المعروفين كبرت — دي مفروض تقلّ بس، مش تبقى مكان نرمي فيه الجديد');

        $this->assertLessThanOrEqual(0, count(self::KNOWN_MODULES),
            'قائمة معروفي الموديولات كبرت — دي مفروض تقلّ بس');

        $this->assertLessThanOrEqual(0, count(self::KNOWN_SEEDERS),
            'قائمة الميجريشنز اللي بتنادي سيدرز كبرت — دي مفروض تقلّ بس');

        $missing = array_values(array_filter(self::KNOWN, function ($name) {
            return !file_exists(database_path('migrations/' . $name));
        }));

        $missing = array_merge($missing, array_values(array_filter(self::KNOWN_SEEDERS, function ($name) {
            return !file_exists(database_path('migrations/' . $name));
        })));

        $missing = array_merge($missing, array_values(array_filter(self::KNOWN_MODULES, function ($path) {
            return !file_exists(base_path($path));
        })));

        $this->assertSame([], $missing,
            "أسماء في القائمة مش موجودة كملفات — شيلها:\n  " . implode("\n  ", $missing));
    }

    /**
     * Every migration `php artisan migrate` will run, keyed the way the
     * baselines spell it: bare file name under database/migrations,
     * repo-relative path under Modules.
     *
     * @return array<string,string>
     */
    private function migrationFiles(): array
    {
        $files = [];

        foreach (glob(database_path('migrations/*.php')) as $file) {
            $files[basename($file)] = $file;
        }

        foreach (glob(base_path('Modules/*/Database/Migrations/*.php')) as $file) {
            $files[$this->relative($file)] = $file;
        }

        return $files;
    }

    private function relative(string $path): string
    {
        $path = str_replace(chr(92), '/', $path);
        $root = str_replace(chr(92), '/', base_path());

        return ltrim(str_replace($root, '', $path), '/');
    }

    /**
     * @param array<string,array<int,string>> $offenders file key => findings
     */
    private function assertNoNewOffenders(array $offenders, string $message): void
    {
        $new = [];

        foreach ($offenders as $key => $findings) {
            foreach (array_unique($findings) as $finding) {
                if ($this->isBaselined($key, $finding)) {
                    continue;
                }

                $new[] = $key . ': ' . $finding;
            }
        }

        $this->assertSame([], $new, $message . ":\n  " . implode("\n  ", $new));
    }

    /**
     * A baseline forgives the finding it was written for, not the file. A
     * KNOWN_SEEDERS entry that grows an App\Models\ call tomorrow is still new.
     */
    private function isBaselined(string $key, string $finding): bool
    {
        if (in_array($key, self::KNOWN_MODULES, true) || in_array($key, self::KNOWN, true)) {
            return true;
        }

        return in_array($key, self::KNOWN_SEEDERS, true)
            && str_contains($finding, 'Database' . chr(92) . 'Seeders');
    }

    /**
     * Short names bound by `use ...;` in this file, including `use X as Y`.
     *
     * @return array<string,string> short name => FQCN
     */
    private function importedNames(string $code): array
    {
        $imported = [];

        preg_match_all('/^\s*use\s+([A-Za-z0-9_\x5c]+)(?:\s+as\s+([A-Za-z0-9_]+))?\s*;/mi', $code, $m, PREG_SET_ORDER);

        foreach ($m as $use) {
            $short = ($use[2] ?? '') !== '' ? $use[2] : $this->shortName($use[1]);
            $imported[$short] = $use[1];
        }

        return $imported;
    }

    private function shortName(string $fqcn): string
    {
        $at = strrpos($fqcn, chr(92));

        return $at === false ? $fqcn : substr($fqcn, $at + 1);
    }

    /**
     * Class short names that exist under app/ or Modules/ - the names a bare
     * `Foo::` could plausibly have MEANT while PHP resolved it elsewhere.
     *
     * @return array<string,string> short name => first file that defines it
     */
    private function applicationShortNames(): array
    {
        static $names = null;

        if ($names !== null) {
            return $names;
        }

        $names = [];

        foreach ([app_path(), base_path('Modules')] as $root) {
            if (!is_dir($root)) {
                continue;
            }

            $walker = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS)
            );

            foreach ($walker as $file) {
                if ($file->getExtension() !== 'php') {
                    continue;
                }

                $short = $file->getBasename('.php');
                $names[$short] ??= $this->relative($file->getPathname());
            }
        }

        return $names;
    }

    /**
     * Source with comments AND string literals stripped.
     *
     * A class named in a docblock is not a dependency, and neither is one
     * named in a string: a migration writing 'App\\Models\\User' into a
     * morph column is writing a VALUE - history - which is exactly what this
     * guard asks migrations to do instead of reaching for the class.
     */
    private function codeOf(string $path): string
    {
        $out = '';

        foreach (token_get_all(file_get_contents($path)) as $token) {
            if (is_array($token)) {
                if (in_array($token[0], [T_COMMENT, T_DOC_COMMENT, T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE, T_INLINE_HTML], true)) {
                    $out .= str_repeat("\n", substr_count($token[1], "\n"));
                    continue;
                }
                $out .= $token[1];
                continue;
            }
            $out .= $token;
        }

        return $out;
    }
}

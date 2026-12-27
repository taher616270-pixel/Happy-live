<?php

declare(strict_types=1);

namespace App\Features;

use App\Services\Notifications\NotificationTemplates;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use JsonException;

/**
 * `feature:install`. Plans first (dependencies, conflicts, validation, pending migrations, destructive
 * migrations) and only then, with apply(), runs the feature's own migrations, enables the module and creates the
 * `app_features` row CLOSED (status 0). The owner opens it later with `feature:open`.
 *
 * Safe to re-run: migrations that already ran are skipped, an existing `app_features` row is never touched.
 */
final class FeatureInstaller
{
    /** @var array<string,array{dir:string,manifest:array}>|null slug => module on disk (enabled or not) */
    private ?array $disk = null;

    /** @var array<string,array<string,string>> slug => new => old: the renames of users columns whose old column is on the server and whose new one is not, while that feature's migrations run */
    private array $liveRenames = [];
    /** @var (callable(string):int)|null runs one after-install hook command (null: a new PHP process) */
    private $hookRunner = null;

    /**
     * The only drops of a column another feature owns that the guard lets through, by name: a migration that already ran on servers
     * (so it cannot be edited) and that removes a column whose ownership moved. ensureOwnedUserSettingsColumns brings the column back for its
     * new owner. Any other migration that drops a column of a base table it did not add is still refused.
     *
     * An entry names a migration that SAVES what it drops (Mall's copies every value that is not 1 to a backup table and drops the column only when
     * the copy is complete): the install guard (hookDropGuard) lets exactly that drop through even though the column holds data, and
     * `restore` says where the owner's saved values are: when the ensure step adds the column back it puts every saved `value` back (rows still at the
     * column's default only), the same rule as the owner's own migration.
     *
     * @var list<array{slug:string,migration:string,table:string,column:string,reason:string,restore?:array{backup:string,value:int}}>
     */
    public const ALLOWED_OWNER_MOVED_DROPS = [
        [
            'slug' => 'mall',
            'migration' => '2026_11_07_110000_drop_the_dead_entrance_switch_of_user_settings',
            'table' => 'user_settings',
            'column' => 'show_entrance',
            'reason' => 'the entrance switch moved to Gifts 1.2.153; the ensure step after the run puts the column back',
            'restore' => ['backup' => 'f_mall__user_settings_entrance_backup_20261107', 'value' => 0],
        ],
        [
            'slug' => 'chat',
            'migration' => '2026_11_19_000100_remove_the_hide_chat_switch',
            'table' => 'user_settings',
            'column' => 'hide_chat',
            'reason' => 'the chat switch is retired; the migration copies every non-default value before dropping the column',
            'restore' => ['backup' => 'f_chat__hide_chat_backup', 'value' => 1],
        ],
    ];

    /** @var list<array{slug:string,migration:string,table:string,column:string,reason:string,restore?:array{backup:string,value:int}}> */
    private array $allowedDrops = self::ALLOWED_OWNER_MOVED_DROPS;

    /** Replaces the allowlist of owner-moved drops (a test hands in its own entries). */
    public function allowOwnerMovedDropsWith(array $entries): self
    {
        $this->allowedDrops = $entries;

        return $this;
    }

    /**
     * @param string[] $migrations the migrations about to run (names without .php)
     * @return array<string,string[]> table => columns of the allowlist entries among them (signed first-party build only)
     */
    private function ownerMovedDrops(string $slug, array $migrations): array
    {
        $out = [];
        if (! $this->isSignedFirstParty($slug)) {
            return $out;
        }
        foreach ($this->allowedDrops as $e) {
            if ($e['slug'] === $slug && in_array($e['migration'], $migrations, true)) {
                $out[strtolower($e['table'])][] = strtolower($e['column']);
            }
        }

        return $out;
    }

    public function __construct(
        private readonly string $modulesPath,
        private readonly string $statusesFile,
        private readonly ?string $lockFile = null,
        private readonly ?FirstPartyCatalogue $catalogue = null,
        /** @var (callable(string):bool)|null test seam for "is this composer package installed in vendor" */
        private readonly mixed $packageInstalled = null,
        /** test seam for "what this base offers" (the table of base components and their levels); null = this base's own */
        private readonly ?BaseCapabilities $capabilities = null,
    ) {
    }

    /**
     * @return array{slug:string,order:string[],steps:array<string,array>,errors:string[]}
     *   steps[slug] = {module, app_switch, installed, migrations: string[], destructive: string[], violations: array}
     */
    public function plan(string $wanted, bool $allowDowngrade = false): array
    {
        $errors = [];
        $steps = [];
        $order = [];

        $slug = $this->resolveSlug($wanted);
        if ($slug === null) {
            return ['slug' => $wanted, 'order' => [], 'steps' => [], 'errors' => ["No feature.json found for '{$wanted}'."]];
        }

        $visiting = [];
        $versions = InstalledVersions::besideStatuses($this->statusesFile);
        $visit = function (string $s, ?string $because) use (&$visit, &$steps, &$order, &$errors, &$visiting, $versions, $allowDowngrade): void {
            if (isset($steps[$s])) {
                return;
            }
            if (isset($visiting[$s])) {
                $errors[] = "dependency cycle through '{$s}'";

                return;
            }
            $mod = $this->disk()[$s] ?? null;
            if ($mod === null) {
                $errors[] = "'{$because}' requires '{$s}' which is not on disk (Modules/*/feature.json)";

                return;
            }
            $visiting[$s] = true;
            $m = $mod['manifest'];

            if (! $allowDowngrade && ($down = $versions->downgradeProblem($s, is_string($m['version'] ?? null) ? $m['version'] : null)) !== null) {
                $errors[] = "{$s}: {$down}";
            }

            $declared = $this->slotsDeclaredByRequired($m, $s);
            $violations = (new FeatureValidator($this->modulesPath . '/' . $mod['dir'], $this->catalogue, true, true, $declared['slots']))->validate($m);
            foreach ($declared['conflicts'] as $conflict) {
                $violations[] = ['code' => 'bad_manifest_slots', 'path' => 'manifest_slots', 'message' => $conflict];
            }
            foreach ($violations as $x) {
                $errors[] = "{$s}: [{$x['code']}] {$x['path']} {$x['message']}";
            }

            // the base is not older than the feature asks (requires base:<component>@<level>): the plan stops here with the sentence, before a migration
            // runs, instead of installing what fails the first time it uses what this base does not have
            foreach (($this->capabilities ?? new BaseCapabilities())->problems($m, $s) as $sentence) {
                $errors[] = $sentence;
            }

            // the composer packages of the module (Modules/<Dir>/composer.json): in composer.lock is the contract item `packages` above; installed in
            // vendor is checked here, so a missing package stops the install with the command instead of a "Class not found" when the feature runs
            if (! in_array('contract_packages', array_column($violations, 'code'), true)) {
                foreach (FeaturePackages::missingFromVendor($this->modulesPath . '/' . $mod['dir'], $this->packageInstalled) as $r) {
                    $errors[] = "{$s}: [packages] Modules/{$mod['dir']}/composer.json:{$r['line']} " . FeaturePackages::vendorMessage($r['package'], $r['constraint']);
                }
            }

            // S4: a refused panel slot (a '*' permission, a bad menu uri...) stops the plan here, before any migration runs
            foreach ((new PanelSlotsApplier())->problems($m, $s) as $problem) {
                $errors[] = "{$s}: {$problem}";
            }

            // the notifications of the feature (slots.notification_types): a bad declaration stops the plan before any migration runs
            foreach (NotificationTemplates::parseSlot($m['slots']['notification_types'] ?? [], $s)[1] as $problem) {
                $errors[] = "{$s}: {$problem}";
            }

            foreach (ArtisanNamespaces::foreign($s, ArtisanNamespaces::moduleNamespace($m, $mod['dir'])) as $cmd) {
                $errors[] = "{$s}: the slug collides with the existing artisan command '{$cmd}', which this feature does not define";
            }

            foreach ($this->hardDependencies($m) as $dep) {
                $visit($dep, $s);
            }
            foreach ((array) ($m['conflicts'] ?? []) as $c) {
                $c = $this->bareSlug((string) $c);
                if (isset($this->disk()[$c]) && $this->isInstalled($c)) {
                    $errors[] = "{$s} conflicts with '{$c}' which is installed";
                }
            }

            // C1: the shared components this feature needs (transitive), checked against the catalogue
            $composed = ComponentComposer::default()->compose([$s => $m]);
            foreach ($composed['problems'] as $p) {
                $errors[] = $p;
            }

            $migrations = $this->pendingMigrations($mod['dir']);
            $cleared = [];
            $guarded = [];
            $droppedTables = [];
            $steps[$s] = [
                'components' => $composed['by_feature'][$s] ?? [],
                'module' => $mod['dir'],
                'app_switch' => is_string($m['app_switch'] ?? null) ? $m['app_switch'] : $s,
                'installed' => $this->isInstalled($s),
                'migrations' => $migrations,
                'upgrade_tasks' => UpgradeTasks::plannedFor($s, $m),
                'destructive' => $this->destructive($mod['dir'], $migrations, $s, $m, ! $this->isInstalled($s), $cleared, $guarded, $droppedTables),
                'cleared_drops' => $cleared,
                'dropped_tables' => $droppedTables,
                'guard_tables' => $guarded,
                'violations' => $violations,
            ];
            foreach ($steps[$s]['destructive'] as $d) {
                $errors[] = "{$s}: destructive migration - {$d}";
            }
            unset($visiting[$s]);
            $order[] = $s;
        };
        $visit($slug, null);

        return ['slug' => $slug, 'order' => $order, 'steps' => $steps, 'errors' => array_values(array_unique($errors))];
    }

    /**
     * Why the module of an installed or installable $slug is not the signed build of its name (a changed byte, a forged or another
     * folder's signature, a reserved name), or null. feature:upgrade asks before it plans or plants anything.
     */
    public function signatureProblem(string $slug): ?string
    {
        $mod = $this->disk()[$slug] ?? null;

        return $mod === null ? "No feature.json found for '{$slug}'." : ($this->catalogue ?? FirstPartyCatalogue::default())->problemInFull($slug, $this->modulesPath . '/' . $mod['dir']);
    }

    /**
     * signatureProblem() for the owner of the server: the feature, its folder, why it was refused and what to do about it; null when the build is
     * the signed one. The name is the slug: the shown name is in the module's own files, and nothing of a refused module is read as code.
     */
    public function signatureRefusal(string $slug): ?string
    {
        if (($why = $this->signatureProblem($slug)) === null) {
            return null;
        }
        $folder = 'Modules/' . ($this->disk()[$slug]['dir'] ?? $slug);

        return "the signature of {$slug} ({$folder}) was refused, so it was not updated and stays off; its data was not touched.\n"
            . "  Why: {$why}\n"
            . "  What to do: download {$slug} again from the market, delete the folder {$folder} and put the one of the download in its place (do not copy over the old one)."
            . " If the server runs in Docker, build the image again. Then run `php artisan feature:validate {$slug}`, and when it answers OK, `php artisan appgo:sync`.";
    }

    /**
     * For the owner of the server: which feature $slug needs is not on disk, and what to do; null when nothing is missing. feature:upgrade leaves such a
     * feature as it is. The order matters: the install, the upgrade (its migrations), then the sync (its seeders, which an update left out and the upgrade does
     * not run). The way to take it out is the switch file: feature:remove does not see a feature that does not load.
     */
    public function missingRequirement(string $slug): ?string
    {
        $missing = MissingRequirements::of($slug, array_map(static fn (array $d): array => $d['manifest'], $this->disk()));
        if ($missing === []) {
            return null;
        }
        $dir = $this->disk()[$slug]['dir'];
        $installs = implode(', then ', array_map(static fn (string $m): string => "`php artisan feature:install {$m} --apply`", $missing));

        return "{$slug} needs " . implode(', ', $missing) . ", which is not on this server, so {$slug} does not run and was not updated; its data was not touched.\n"
            . '  What to do, in this order and before the next update: put ' . implode(', ', $missing) . " in Modules/ (download it from the market), run {$installs}"
            . " (in production take a backup first and add --backup-done), then `php artisan feature:upgrade {$slug} --apply`, then `php artisan appgo:sync`."
            . " If you do not want {$slug}, set \"{$dir}\": false in {$this->statusesFile}.";
    }

    /** @return array<string,string> slug => missingRequirement() of every installed feature that has one */
    public function missingRequirements(): array
    {
        $out = [];
        foreach (array_keys($this->installed()) as $slug) {
            if (($why = $this->missingRequirement((string) $slug)) !== null) {
                $out[$slug] = $why;
            }
        }

        return $out;
    }

    /**
     * The sentence for what an installed feature's manifest asks of the base that this base does not offer (a newer build of the feature dropped
     * onto an older base), or null. feature:upgrade asks before it plants anything.
     */
    public function baseProblem(string $slug, array $manifest): ?string
    {
        return ($this->capabilities ?? new BaseCapabilities())->problem($manifest, $slug);
    }

    /**
     * The version half of `requires` (and of a versioned `conflicts`) against
     * the features on disk: a known violation is a warning, any other is an
     * error. feature:upgrade asks before it plants anything.
     *
     * @return array{errors:list<string>,warnings:list<string>}
     */
    public function requiresProblems(string $slug, array $manifest): array
    {
        $versions = RequiresVersions::versionsOf(array_map(
            static fn (array $d): array => $d['manifest'],
            $this->disk()
        ));
        $problems = RequiresVersions::problems($slug, $manifest, $versions);
        $installedVersions = array_filter(
            $versions,
            fn (string $dep): bool => $this->isInstalled($dep),
            ARRAY_FILTER_USE_KEY
        );
        foreach (RequiresVersions::conflicting($slug, $manifest, $installedVersions) as $conflict) {
            $problems['errors'][] = $conflict['sentence'];
        }

        return $problems;
    }

    /**
     * The migrations an installed feature gained since its install (a new version of the module ships new files in
     * Database/Migrations). feature:upgrade is the update path of a buyer, so it runs them the way the install does: the same
     * destructive scan and the same guard on the base's tables. With $run false nothing runs and the names are only returned.
     *
     * @return string[] the migrations that were (or, when $run is false, would be) run
     */
    public function migrateInstalled(string $slug, array $manifest, bool $run): array
    {
        $dir = $this->disk()[$slug]['dir'];
        $pending = $this->pendingMigrations($dir);
        if ($pending === []) {
            return [];
        }
        foreach ($this->destructive($dir, $pending, $slug, $manifest) as $d) {
            throw new FeatureInstallRefused("{$slug}: destructive migration - {$d}");
        }
        if (! $run) {
            return $pending;
        }
        $walletArchived = $this->archiveWalletTablesBeforeRetirement($slug, $pending);
        $renamedHad = $this->renamedUsersColumnsBefore($slug);
        $before = $this->snapshot($slug, $manifest);
        $exit = Artisan::call('migrate', [
            '--path' => $this->modulesPath . '/' . $dir . '/Database/Migrations',
            '--realpath' => true,
            '--force' => true,
        ]);
        if ($exit !== 0) {
            throw new \RuntimeException("migrate failed for {$slug}: " . trim(Artisan::output()));
        }
        $changes = $this->baseChanges(
            $before,
            $this->snapshot($slug, $manifest),
            $this->declaredAlters($manifest),
            $slug,
            array_map('strtolower', (array) ($manifest['slots']['data']['tables'] ?? [])),
            array_merge_recursive($this->retiredColumns($slug, $manifest), $this->ownerMovedDrops($slug, $pending)),
            $walletArchived,
            $this->safeWidenedColumns($slug, $pending),
        );
        $changes = array_merge($changes, $this->lostRenamedUsersColumns($slug, $renamedHad));
        if ($changes !== []) {
            throw new BaseTableChanged($slug, $changes);
        }

        return $pending;
    }
    public function recordVersion(string $slug, array $manifest): void
    {
        InstalledVersions::besideStatuses($this->statusesFile)->record($slug, is_string($manifest['version'] ?? null) ? $manifest['version'] : null);
    }

    public function downgradeProblem(string $slug, array $manifest): ?string
    {
        return InstalledVersions::besideStatuses($this->statusesFile)->downgradeProblem($slug, is_string($manifest['version'] ?? null) ? $manifest['version'] : null);
    }

    /**
     * Runs a plan that has no errors and returns what was done. If a feature's migration changed anything that
     * already existed in a table outside the feature (a column, an index, a key, a trigger), it stops BEFORE the
     * module is enabled and before the app_features row exists, and throws BaseTableChanged (DDL cannot be rolled
     * back: restore from the backup).
     *
     * @return array{installed:string[],migrated:string[],opened_rows:string[],seeded:string[],backfilled:array<string,int>,upgrade_tasks?:array<string,int>,after_install?:array<string,array{ran:bool,ok:bool}>}
     */
    public function apply(array $plan): array
    {
        if ($plan['errors'] !== []) {
            throw new \LogicException('Refusing to apply a plan with errors.');
        }
        $done = ['installed' => [], 'migrated' => [], 'opened_rows' => [], 'seeded' => [], 'backfilled' => []];

        foreach ($plan['order'] as $slug) {
            $step = $plan['steps'][$slug];
            $manifest = $this->disk()[$slug]['manifest'];

            // F2b again at the moment of running code: the folder may have changed since plan()
            $reason = ($this->catalogue ?? FirstPartyCatalogue::default())->problemInFull($slug, $this->modulesPath . '/' . $step['module']);
            if ($reason !== null) {
                throw new FeatureInstallRefused($reason);
            }

            if ($step['migrations'] !== []) {
                $walletArchived = $this->archiveWalletTablesBeforeRetirement($slug, $step['migrations']);
                $renamedHad = $this->renamedUsersColumnsBefore($slug);
                $before = $this->snapshot($slug, $manifest);
                self::hookDropGuard();
                self::$guardOn = true;
                self::$guardTables = ! ($step['installed'] ?? false);
                self::$guardAllowedColumns = [];
                self::$guardAllowedTables = array_fill_keys(array_map('strtolower', $walletArchived), true);
                foreach ($this->ownerMovedDrops($slug, $step['migrations']) as $table => $columns) {
                    foreach ($columns as $column) {
                        self::$guardAllowedColumns[$table . '.' . $column] = true;
                    }
                }
                $seenEmpty = [];
                self::$droppedEmpty = [];
                self::$tablesBefore = self::$guardTables ? self::baseTableNames() : [];
                try {
                    $exit = Artisan::call('migrate', [
                        '--path' => $this->modulesPath . '/' . $step['module'] . '/Database/Migrations',
                        '--realpath' => true,
                        '--force' => true,
                    ]);
                } finally {
                    self::$guardOn = false;
                    self::$guardTables = false;
                    self::$guardAllowedColumns = [];
                    self::$guardAllowedTables = [];
                    $seenEmpty = self::$droppedEmpty;
                    self::$tablesBefore = [];
                    self::$droppedEmpty = [];
                }
                if ($exit !== 0) {
                    throw new \RuntimeException("migrate failed for {$slug}: " . trim(Artisan::output()));
                }
                $done['migrated'] = array_merge($done['migrated'], $step['migrations']);
                $changes = $this->baseChanges(
                    $before,
                    $this->snapshot($slug, $manifest),
                    $this->declaredAlters($manifest),
                    $slug,
                    array_map('strtolower', (array) ($manifest['slots']['data']['tables'] ?? [])),
                    array_merge_recursive($this->retiredColumns($slug, $manifest), (array) ($step['cleared_drops'] ?? []), $this->ownerMovedDrops($slug, $step['migrations'])),
                    array_merge((array) ($step['dropped_tables'] ?? []), $seenEmpty, $walletArchived),
                    $this->safeWidenedColumns($slug, $step['migrations']),
                );
                $changes = array_merge($changes, $this->lostRenamedUsersColumns($slug, $renamedHad));
                if ($changes !== []) {
                    throw new BaseTableChanged($slug, $changes);
                }
            }

            // S4: menu rows, permissions and default settings of slots.panel_*; insert-if-missing, before the module is switched on
            (new PanelSlotsApplier($this->modulesPath))->apply($manifest, $slug);

            // the feature's notifications: insert-if-missing rows of notification_templates (the base never depends on them)
            NotificationTemplates::plant(NotificationTemplates::parseSlot($manifest['slots']['notification_types'] ?? [], $slug)[0], $slug);

            // S7: the feature's own seeders (slots.data.seeders), idempotent by contract (insert-if-missing); run before the
            // module is switched on, so a failing one leaves the feature off and the install can simply be run again
            foreach ((array) ($manifest['slots']['data']['seeders'] ?? []) as $seeder) {
                $exit = Artisan::call('db:seed', ['--class' => $seeder, '--force' => true]);
                if ($exit !== 0) {
                    throw new \RuntimeException("seeder {$seeder} failed for {$slug}: " . trim(Artisan::output()));
                }
                $done['seeded'][] = $seeder;
            }

            // S8: what the feature does once for what happened before it was installed (slots.data.backfills): idempotent by
            // contract, run before the module is switched on like the seeders, so a failing one leaves the feature off
            foreach ((array) ($manifest['slots']['data']['backfills'] ?? []) as $backfill) {
                if (! is_string($backfill) || ! class_exists($backfill) || ! is_subclass_of($backfill, \App\Contracts\FeatureBackfill::class)) {
                    throw new FeatureInstallRefused("backfill " . (is_string($backfill) ? $backfill : '?') . " of {$slug} is not a loadable App\Contracts\FeatureBackfill");
                }
                $done['backfilled'][$backfill] = app($backfill)->run();
            }

            // slots.data.upgrade_tasks: the work that needs what the application registers at run time, once, recorded in feature_upgrade_tasks; a failing one stops the install
            // here, before the module is switched on, and is not recorded
            $done['upgrade_tasks'] = array_merge($done['upgrade_tasks'] ?? [], UpgradeTasks::run($slug, $manifest));

            // the settings rows the feature declares in code (FeatureRegistrations::settingDefault): its provider has not registered
            // them in this process (the module is off until the next line), so ask it to, then plant what is missing
            $this->plantSettingDefaults($step['module']);

            $this->enableModule($step['module']);
            FeatureAssets::publish($this->modulesPath . '/' . $step['module']);

            if (Schema::hasTable('app_features') && ! DB::table('app_features')->where('slug', $step['app_switch'])->exists()) {
                // closed on purpose: the owner opens it explicitly (feature:open) after reading the capabilities
                DB::table('app_features')->insert([
                    'name' => $step['app_switch'],
                    'slug' => $step['app_switch'],
                    'status' => 0,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $done['opened_rows'][] = $step['app_switch'];
            }
            InstalledVersions::besideStatuses($this->statusesFile)->record($slug, is_string($manifest['version'] ?? null) ? $manifest['version'] : null);
            $done['installed'][] = $slug;
        }

        // a column a feature owns on user_settings that a later migration of the same plan removed comes back (add-only). It covers EVERY installed
        // feature, not only the ones of this plan (the one that dropped the column may be another); one that fails is said and logged, and the refresh,
        // the translations and the hooks below still run.
        try {
            $done['owned_columns'] = $this->ensureOwnedUserSettingsColumns();
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('feature.install.owned_columns_failed', ['error' => get_class($e) . ' - ' . mb_substr($e->getMessage(), 0, 300)]);
            $done['owned_columns_failed'] = ['*' => get_class($e)];
        }
        if ($this->ownedColumnFailures !== []) {
            $done['owned_columns_failed'] = $this->ownedColumnFailures;
        }

        FeatureRegistry::make()->refresh();
        \App\Admin\Support\BasePermissions::forgetOwners();

        // the feature's admin-written text (slots.translatable) gets its translation keys now, so it shows in the languages screen
        \App\Support\I18n\TranslatableRegistry::backfill();

        $importer = \App\Support\I18n\TranslationImporter::forApp($this->modulesPath, $this->statusesFile);
        // the feature's own lang files (Resources/lang) into the Translations screen: new keys come in and a text that still follows its file
        // is rewritten when the file changed (refresh); a text an admin, the AI or a sheet wrote is never touched
        $importer->importFiles(false, refresh: true);
        // and its app texts (Resources/i18n/app): the language bundle the app downloads gets them, and the version moves on
        $importer->importOwnedAppAssets(false, refresh: true);
        \App\Support\I18n\TranslationStats::recompute();

        // slots.hooks.after_any_install: what the features that are on ask for once the whole plan is installed
        $hooks = $this->runAfterInstallHooks();
        if ($hooks !== []) {
            $done['after_install'] = $hooks;
        }

        return $done;
    }

    /**
     * Features upgrade one at a time and a later feature's old migration may drop a user_settings column an earlier one has just added
     * (Mall's drop of show_entrance after Gifts brought it back). Once every migration of the run is done, each installed feature's own
     * columns (Database/user-settings-columns.json, the ones the base does not own and no legacy migration of the feature drops) that the
     * table lacks are added with the declared definition. Add-only and idempotent: a column that exists is never touched, nothing is dropped.
     *
     * The default (null) is EVERY installed feature, also for feature:install of one feature: a column some other installed feature owns and a
     * migration took away is the same bug whoever asked (pinned by test_feature_install_ends_with_the_missing_owned_column_added). A feature whose build
     * does not pass the signature check is skipped. A column that fails to add is recorded in ownedColumnFailures() and the next one is still tried.
     *
     * @param string[]|null $slugs null = every installed feature
     * @return string[] "table.column" of what was added (or would be, when $run is false)
     */
    public function ensureOwnedUserSettingsColumns(?array $slugs = null, bool $run = true): array
    {
        $this->ownedColumnFailures = [];
        if (! Schema::hasTable('user_settings')) {
            return [];
        }
        $base = array_keys((array) (json_decode((string) @file_get_contents(base_path('database/schema/user-settings-columns.json')), true)['columns'] ?? []));
        $added = [];
        foreach ($slugs ?? array_keys($this->installed()) as $slug) {
            $dir = $this->disk()[$slug]['dir'] ?? null;
            // a build that is not the signed one (changed, forged, copied) neither plans nor plants, and does not get its columns added either
            // and a feature that cannot load (one it needs is not on disk) is left as it is
            if ($dir === null || $this->signatureProblem($slug) !== null || $this->missingRequirement((string) $slug) !== null) {
                continue;
            }
            $columns = (array) (json_decode((string) @file_get_contents($this->modulesPath . '/' . $dir . '/Database/user-settings-columns.json'), true)['columns'] ?? []);
            $dropped = array_map('strtolower', $this->droppedByLegacyMigrations($slug, $dir, 'user_settings'));
            foreach ($columns as $name => $spec) {
                if (in_array($name, $base, true) || in_array(strtolower((string) $name), $dropped, true) || Schema::hasColumn('user_settings', (string) $name)) {
                    continue;
                }
                $definition = self::columnDefinition((string) $name, (array) $spec);
                if ($definition === null) {
                    continue;
                }
                // one column at a time: a failing one is reported and the next is still tried
                try {
                    if ($run) {
                        DB::statement('ALTER TABLE `user_settings` ADD COLUMN `' . $name . '` ' . $definition);
                        $this->restoreSavedValues((string) $name);
                    }
                    $added[] = 'user_settings.' . $name;
                } catch (\Throwable $e) {
                    $this->ownedColumnFailures['user_settings.' . $name] = get_class($e) . ' - ' . mb_substr($e->getMessage(), 0, 200);
                    \Illuminate\Support\Facades\Log::error('feature.owned_column_failed', ['column' => 'user_settings.' . $name, 'error' => $this->ownedColumnFailures['user_settings.' . $name]]);
                }
            }
        }

        return $added;
    }

    /** @var array<string,string> "table.column" => why it could not be added, of the last ensureOwnedUserSettingsColumns */
    private array $ownedColumnFailures = [];

    /** @return array<string,string> what the last ensure step could not add (empty when it all went through) */
    public function ownedColumnFailures(): array
    {
        return $this->ownedColumnFailures;
    }

    /**
     * A column that comes back after an allowlisted drop gets the owner's saved values back: the rows of the backup table that held `value` (a person's
     * own choice, 0) are put on the rows that are still at the column's default. The same rule as the owner's own migration, and run only for a column this
     * step has just added, so a column that is already there is never touched.
     */
    private function restoreSavedValues(string $column): void
    {
        foreach ($this->allowedDrops as $e) {
            $restore = $e['restore'] ?? null;
            if (! is_array($restore) || strtolower($e['table']) !== 'user_settings' || strtolower($e['column']) !== strtolower($column)
                || ! Schema::hasTable($restore['backup']) || ! Schema::hasColumn($restore['backup'], $column)) {
                continue;
            }
            $default = DB::selectOne("SELECT COLUMN_DEFAULT AS d FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'user_settings' AND column_name = ?", [$column])->d ?? null;
            $rows = DB::table('user_settings as s')->join($restore['backup'] . ' as b', 'b.id', '=', 's.id')->where('b.' . $column, $restore['value']);
            $default === null ? $rows->whereNull('s.' . $column) : $rows->where('s.' . $column, $default);
            $rows->update(['s.' . $column => $restore['value']]);
        }
    }

    /** the column definition a user-settings-columns.json spec declares; null for a name or type this step does not build (nothing is added then) */
    private static function columnDefinition(string $name, array $spec): ?string
    {
        $type = strtolower((string) ($spec['type'] ?? ''));
        if (preg_match('/^[A-Za-z0-9_]+$/', $name) !== 1 || ! in_array($type, ['tinyint', 'smallint', 'int', 'bigint', 'varchar', 'text', 'decimal'], true)) {
            return null;
        }
        $numeric = in_array($type, ['tinyint', 'smallint', 'int', 'bigint', 'decimal'], true);
        $length = $spec['length'] ?? null;
        $sql = $type;
        if (in_array($type, ['varchar', 'tinyint', 'smallint', 'int', 'bigint'], true) && is_numeric($length)) {
            $sql .= '(' . (int) $length . ')';
        } elseif ($type === 'decimal') {
            $sql .= '(' . (is_numeric($length) ? (int) $length : 10) . ',' . (is_numeric($spec['precision'] ?? null) ? (int) $spec['precision'] : 0) . ')';
        } elseif ($type === 'varchar') {
            $sql .= '(255)';
        }
        if (! empty($spec['unsigned']) && $numeric) {
            $sql .= ' unsigned';
        }
        $sql .= empty($spec['nullable']) ? ' NOT NULL' : ' NULL';
        $default = $spec['default'] ?? null;
        if ($default !== null && $type !== 'text') {
            if ($numeric) {
                if (! is_numeric($default)) {
                    return null;   // a number column whose default is not a number is not something to guess at
                }
                $sql .= ' DEFAULT ' . (string) (0 + $default);
            } else {
                $sql .= ' DEFAULT ' . DB::getPdo()->quote((string) $default);   // a text column keeps its default as the text it is ('007' stays '007')
            }
        }

        return $sql;
    }
    /**
     * Replaces the process-running step of the after-install hooks (a test hands in a closure that records the command and answers its exit code).
     *
     * @param callable(string):int $runner
     */
    public function runHooksWith(callable $runner): self
    {
        $this->hookRunner = $runner;

        return $this;
    }

    /**
     * The commands of slots.hooks.after_any_install of the features that are switched on (modules_statuses), each once, in one new PHP process
     * (the registry of this process was built before the plan): a command that fails or runs out of time is a warning, never an exception, because
     * the install is done and the commands are idempotent. Unit tests run nothing unless a runner was handed in.
     *
     * @return array<string, array{ran: bool, ok: bool}>
     */
    private function runAfterInstallHooks(): array
    {
        $runner = $this->hookRunner;
        if ($runner === null && app()->runningUnitTests()) {
            return [];
        }
        $on = $this->statuses();
        $commands = [];
        foreach ($this->disk() as $slug => $entry) {
            if (($on[$entry['dir']] ?? false) !== true) {
                continue;
            }
            foreach ((array) ($entry['manifest']['slots']['hooks'][HooksSpec::AFTER_ANY_INSTALL] ?? []) as $cmd) {
                // the validator refuses a command outside the feature's own namespace; checked again here, where code is run
                if (is_string($cmd) && str_starts_with($cmd, $slug . ':')) {
                    $commands[$cmd] = true;
                }
            }
        }
        $runner ??= static function (string $cmd): int {
            $process = new \Symfony\Component\Process\Process([PHP_BINARY, base_path('artisan'), $cmd, '--no-interaction'], base_path(), null, null, 120);
            $process->run();

            return (int) $process->getExitCode();
        };
        $out = [];
        foreach (array_keys($commands) as $cmd) {
            try {
                $ok = $runner($cmd) === 0;
            } catch (\Throwable $e) {
                $ok = false;
                report($e);
            }
            if (! $ok) {
                \Illuminate\Support\Facades\Log::warning("after-install hook {$cmd} did not finish OK; run it by hand: php artisan {$cmd}");
            }
            $out[$cmd] = ['ran' => true, 'ok' => $ok];
        }

        return $out;
    }

    // ------------------------------------------------------------------ internals

    private function plantSettingDefaults(string $dir): void
    {
        $file = $this->modulesPath . '/' . $dir . '/module.json';
        $module = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        foreach ((array) (is_array($module) ? ($module['providers'] ?? []) : []) as $provider) {
            if (is_string($provider) && class_exists($provider) && method_exists($provider, 'registerFeatureRegistrations')
                && (new \ReflectionMethod($provider, 'registerFeatureRegistrations'))->isStatic()) {
                $provider::registerFeatureRegistrations();
            }
        }
        $exit = Artisan::call('db:seed', ['--class' => \Database\Seeders\FeatureFlagsDefaultsSeeder::class, '--force' => true]);
        if ($exit !== 0) {
            throw new \RuntimeException("setting defaults failed for {$dir}: " . trim(Artisan::output()));
        }
    }

    /** @return array<string,array{dir:string,manifest:array}> */
    private function disk(): array
    {
        if ($this->disk !== null) {
            return $this->disk;
        }
        $out = [];
        $dirs = is_dir($this->modulesPath) ? (scandir($this->modulesPath) ?: []) : [];
        sort($dirs, SORT_STRING);
        foreach ($dirs as $dir) {
            $file = $this->modulesPath . '/' . $dir . '/feature.json';
            if ($dir === '.' || $dir === '..' || ! is_file($file)) {
                continue;
            }
            try {
                $m = json_decode((string) file_get_contents($file), true, 64, JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                continue;
            }
            if (is_array($m) && is_string($m['slug'] ?? null)) {
                $out[$m['slug']] = ['dir' => $dir, 'manifest' => $m];
            }
        }

        return $this->disk = $out;
    }

    private function resolveSlug(string $wanted): ?string
    {
        if (isset($this->disk()[$wanted])) {
            return $wanted;
        }
        foreach ($this->disk() as $slug => $mod) {
            if ($mod['dir'] === $wanted) {
                return $slug;
            }
        }

        return null;
    }

    private function bareSlug(string $dep): string
    {
        return explode('@', $dep, 2)[0];
    }

    /**
     * The `manifest_slots` of this feature and of the features it requires (transitively), read from their feature.json on disk: the slots a required
     * feature owns are official for this plan even when its provider has not registered them yet (a clean install plans before the required feature boots).
     * Only what the requires chain declares: a slot nobody in it declares stays an `unknown_slot`. A slot two features declare (with another shape, or
     * as two owners: ManifestSlots allows one owner) is a conflict, never a silent win of the first one.
     *
     * @return array{slots:array<string,string>, conflicts:list<string>} slot name => shape; the conflicts as sentences
     */
    private function slotsDeclaredByRequired(array $m, string $self): array
    {
        $slots = [];
        $owners = [];
        $conflicts = [];
        $take = function (string $owner, array $manifest) use (&$slots, &$owners, &$conflicts): void {
            foreach (FeatureValidator::declaredSlots($manifest) as $name => $shape) {
                if (isset($owners[$name]) && $owners[$name] !== $owner) {
                    $conflicts[$name] = "manifest slot '{$name}' is declared by both '{$owners[$name]}' ({$slots[$name]}) and '{$owner}' ({$shape})";

                    continue;
                }
                $owners[$name] = $owner;
                $slots[$name] = $shape;
            }
        };
        $take($self, $m);
        $seen = [$self => true];
        $queue = $this->hardDependencies($m);
        while ($queue !== []) {
            $dep = array_shift($queue);
            if (isset($seen[$dep]) || ! isset($this->disk()[$dep])) {
                continue;
            }
            $seen[$dep] = true;
            $dm = $this->disk()[$dep]['manifest'];
            $take($dep, $dm);
            array_push($queue, ...$this->hardDependencies($dm));
        }

        return ['slots' => array_diff_key($slots, $conflicts), 'conflicts' => array_values($conflicts)];
    }

    /** @return string[] slugs this feature cannot be installed without (base:* are base components, not features: BaseCapabilities compares their level) */
    private function hardDependencies(array $m): array
    {
        $out = [];
        foreach ((array) ($m['requires'] ?? []) as $r) {
            if (is_string($r) && ! str_starts_with($r, 'base:')) {
                $out[] = $this->bareSlug($r);
            }
        }
        if (($m['kind'] ?? null) === 'addon' && is_string($m['parent'] ?? null)) {
            $out[] = $m['parent'];
        }

        return array_values(array_unique($out));
    }

    /**
     * The installed features (module on, switch row present) with their manifests on disk. A feature named by slug or module
     * folder narrows it to that one (empty when it is not installed or not on disk).
     *
     * @return array<string,array>
     */
    public function installed(?string $wanted = null): array
    {
        $only = $wanted === null ? null : $this->resolveSlug($wanted);
        if ($wanted !== null && $only === null) {
            return [];
        }
        $out = [];
        foreach ($this->disk() as $slug => $mod) {
            if (($only === null || $only === $slug) && $this->isInstalled($slug)) {
                $out[$slug] = $mod['manifest'];
            }
        }

        return $out;
    }

    private function isInstalled(string $slug): bool
    {
        $mod = $this->disk()[$slug] ?? null;
        if ($mod === null || ! Schema::hasTable('app_features')) {
            return false;
        }
        $switch = is_string($mod['manifest']['app_switch'] ?? null) ? $mod['manifest']['app_switch'] : $slug;

        return $this->moduleEnabled($mod['dir']) && DB::table('app_features')->where('slug', $switch)->exists();
    }

    /**
     * A server that ran as one application (Meow Live) has module folders switched on (or not listed at all) in modules_statuses.json. A first-party feature that has no signed build
     * yet (still under test) cannot be loaded from a release build: it is switched OFF in the switch file, its tables and rows are not touched, and it can be
     * installed the day its signed build ships. Only the switch file changes; returns the slugs closed.
     *
     * @return string[]
     */
    public function closeUnreleased(bool $run): array
    {
        $on = $this->statuses();
        $catalogue = $this->catalogue ?? FirstPartyCatalogue::default();
        $closed = [];
        foreach ($this->disk() as $slug => $entry) {
            // on, or no key at all (a server that never listed it): both become an explicit false
            if (($on[$entry['dir']] ?? null) !== false && $catalogue->isUnreleased($slug)) {
                $closed[] = $slug;
                if ($run) {
                    (new ModuleStatuses($this->statusesFile, $this->modulesPath))->switchOff($entry['dir']);
                }
            }
        }

        return $closed;
    }

    /** @return array<string,bool> a missing file is a base alone (every module off); an empty or corrupt one is a loud failure, never "{}" */
    private function statuses(): array
    {
        return (new ModuleStatuses($this->statusesFile, $this->modulesPath))->all();
    }

    private function moduleEnabled(string $dir): bool
    {
        return ($this->statuses()[$dir] ?? false) === true;
    }

    private function enableModule(string $dir): void
    {
        $map = $this->statuses();
        if (($map[$dir] ?? false) === true) {
            return;
        }
        $map[$dir] = true;
        $tmp = $this->statusesFile . '.' . bin2hex(random_bytes(4)) . '.tmp';
        file_put_contents($tmp, json_encode($map, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);
        if (! @rename($tmp, $this->statusesFile)) {
            @unlink($this->statusesFile);
            rename($tmp, $this->statusesFile);
        }
        ModuleStatuses::forgetCaches();
    }

    /**
     * One install at a time on this host: plan + apply run inside this lock, and the statuses file is re-read
     * inside it (enableModule reads it again at write time).
     *
     * @template T
     * @param callable():T $fn
     * @return T
     */
    public function withLock(callable $fn, int $waitSeconds = 60)
    {
        $path = $this->lockFile ?? $this->statusesFile . '.lock';
        $h = fopen($path, 'c');
        if ($h === false) {
            throw new FeatureInstallRefused("Cannot open lock file {$path}");
        }
        try {
            $deadline = microtime(true) + $waitSeconds;
            while (! flock($h, LOCK_EX | LOCK_NB)) {
                if (microtime(true) >= $deadline) {
                    throw new FeatureInstallRefused('Another feature install is running on this host; try again when it finishes.');
                }
                usleep(100000);
            }
            try {
                return $fn();
            } finally {
                flock($h, LOCK_UN);
            }
        } finally {
            fclose($h);
        }
    }

    /** @return string[] migration names (without .php) of the module that have not run yet */
    private function pendingMigrations(string $dir): array
    {
        $files = glob($this->modulesPath . '/' . $dir . '/Database/Migrations/*.php') ?: [];
        sort($files, SORT_STRING);
        $names = array_map(fn ($f) => basename($f, '.php'), $files);
        if ($names === []) {
            return [];
        }
        $ran = Schema::hasTable('migrations') ? DB::table('migrations')->whereIn('migration', $names)->pluck('migration')->all() : [];

        return array_values(array_diff($names, $ran));
    }

    /**
     * EARLY WARNING, not a guarantee (see MigrationScanner). Only our own reviewed catalogue is installed;
     * the real net for those is the before/after table snapshot in apply().
     *
     * @param string[] $migrations
     * @return string[]
     */
    private function destructive(string $dir, array $migrations, string $slug, array $manifest, bool $clean = false, array &$cleared = [], array &$guarded = [], array &$droppedTables = []): array
    {
        $out = [];
        $allowed = array_merge(
            (array) ($manifest['slots']['data']['tables'] ?? []),
            $this->declaredDmlTables($manifest),
        );
        // an ORIGINAL migration of a feature that used to live in the base (first-party, signed, never editable) may
        // be listed in slots.data.legacy_migrations: its old dropColumn/change/unguarded create is not scanned again
        // ONLY for a folder that is the signed build of this slug: an unsigned or edited module gets the full scan whatever it lists
        $catalogue = $this->catalogue ?? FirstPartyCatalogue::default();
        $signed = $catalogue->entry($slug) !== null && $catalogue->problemInFull($slug, $this->modulesPath . '/' . $dir) === null;
        $legacy = $signed
            ? array_map(fn ($n) => preg_replace('/\.php$/', '', (string) $n), (array) ($manifest['slots']['data']['legacy_migrations'] ?? []))
            : [];
        foreach ($migrations as $name) {
            if (in_array($name, $legacy, true)) {
                continue;
            }
            $src = (string) file_get_contents($this->modulesPath . '/' . $dir . '/Database/Migrations/' . $name . '.php');
            $up = MigrationScanner::upSource($src);
            $walletArchiveMigration = $this->reviewedWalletArchiveMigration($slug, $name, $src);
            if ($walletArchiveMigration) {
                $droppedTables = array_values(array_unique(array_merge($droppedTables, ['core_wallet_transactions', 'core_wallets'])));
            }
            if (($hit = MigrationScanner::destructive($up)) !== null && ! $this->reviewedSafeWideningMigration($slug, $name, $src) && ! $walletArchiveMigration) {
                // a CLEAN install (the feature is not installed) only guards data: a column drop whose columns hold nothing loses nothing, and the
                // columns of other tables it takes along are let through the base-table net of apply(). An upgrade keeps the full refusal.
                $drops = $clean && $signed && MigrationScanner::onlyDropsOrRenamesColumns(MigrationScanner::resolveConstants($src, $up))
                    ? (MigrationScanner::dropsColumns($up) ? $this->emptyDroppedColumns($src, $up) : ['columns' => [], 'holds' => [], 'tables' => []])
                    : null;
                // a rename on a table that is not the feature's would only be reported by the base-table net AFTER it ran: refused here, before
                if ($drops !== null && preg_match('/\brenameColumn\b/i', $up) && ! $this->renamesOnlyOwnTables($src, $up, $slug, $manifest)) {
                    $out[] = "{$name}: '{$hit}' - renames a column of a table that is not the feature's own";
                    continue;
                }
                // the tables it drops by name: a table that holds a row is data, one that is missing or empty loses nothing
                if ($drops !== null) {
                    foreach (MigrationScanner::droppedTables($src, $up) as $t) {
                        if (Schema::hasTable($t) && DB::table($t)->exists()) {
                            $drops['holds'][] = "table {$t}";
                        } else {
                            $droppedTables[] = $t;
                        }
                    }
                }
                if ($drops === null || $drops['holds'] !== []) {
                    $out[] = "{$name}: '{$hit}'" . ($drops !== null ? ' - holds data: ' . implode(', ', $drops['holds']) : '');
                } else {
                    $guarded = array_values(array_unique(array_merge($guarded, $drops['tables'])));
                    foreach ($drops['columns'] as $t => $cols) {
                        $cleared[$t] = array_values(array_unique(array_merge($cleared[$t] ?? [], $cols)));
                    }
                }
            }
            foreach (CreateGuard::unguarded($src) as $t) {
                // The exact signed VoiceRooms widening migration guards its backup with hasTable && exists;
                // CreateGuard intentionally does not parse compound conditions.
                if ($this->reviewedSafeWideningMigration($slug, $name, $src) && str_starts_with($t, 'f_voice_rooms__')) {
                    continue;
                }
                $out[] = "{$name}: creates {$t} without a Schema::hasTable guard in front of it (a table that already exists must not fail the install)";
            }
            foreach (MigrationScanner::dml($up, $slug, array_map('strval', $allowed)) as $w) {
                if ($walletArchiveMigration && preg_match('/\\b(?:admin_menu|admin_role_menu|admin_permissions|admin_role_permissions|admin_user_permissions)\\b/i', $w)) {
                    continue; // exact signed migration removes only the retired admin navigation/permission rows
                }
                $out[] = "{$name}: write outside the feature - {$w} (declare it in slots.data.alters kind dml once reviewed)";
            }
        }

        return $out;
    }

    /**
     * The columns a column-dropping migration may take away, read for what they hold NOW. A table that does not exist yet is the feature's own,
     * made by an earlier migration of the same install: nothing in it. A table that exists is asked for every name the migration writes that is
     * one of its columns: a value that is not null, empty or zero is data (a string, even '0.5', counts), and then the drop is refused as before.
     *
     * @return array{columns:array<string,string[]>,holds:string[]}|null null when the tables cannot be read from the text
     */
    private function emptyDroppedColumns(string $src, string $up): ?array
    {
        $targets = MigrationScanner::dropTargets($src, $up);
        if ($targets === null) {
            return null;
        }
        $columns = [];
        $holds = [];
        $tables = [];
        foreach ($targets['tables'] as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            $tables[] = strtolower($table);
            foreach ($targets['names'] as $col) {
                if (! Schema::hasColumn($table, $col)) {
                    continue;
                }
                $columns[strtolower($table)][] = strtolower($col);
                if (self::columnHolds($table, $col)) {
                    $holds[] = "{$table}.{$col}";
                }
            }
        }

        return ['columns' => $columns, 'holds' => $holds, 'tables' => $tables];
    }

    /** every table the migration alters through the schema builder is one of the feature's own (declared, created by its migrations, or f_<slug>__*) */
    private function renamesOnlyOwnTables(string $src, string $up, string $slug, array $manifest): bool
    {
        $targets = MigrationScanner::dropTargets($src, $up);
        if ($targets === null) {
            return false;
        }
        $own = array_merge(
            array_map('strtolower', (array) ($manifest['slots']['data']['tables'] ?? [])),
            $this->createdByOwnMigrations($slug, $manifest),
        );
        // only the Schema::table block(s) that rename (a drop on another table in the same migration is the hook's and the data check's)
        $renamed = [];
        foreach (preg_split('/(?=Schema::table\()/', MigrationScanner::resolveConstants($src, $up)) as $block) {
            if (preg_match('/\brenameColumn\b/i', $block)) {
                if (! preg_match('/^Schema::table\(\s*([\'"])([A-Za-z0-9_]+)\1/', $block, $m)) {
                    return false;
                }
                $renamed[] = $m[2];
            }
        }
        foreach ($renamed as $t) {
            $t = strtolower($t);
            if (! in_array($t, $own, true) && ! str_starts_with($t, "f_{$slug}__")) {
                return false;
            }
        }

        return true;
    }

    /** set while a clean install migrates a feature that drops columns: then EVERY ALTER TABLE ... DROP of that migrate run is checked, on any table (null = off) */
    private static bool $guardOn = false;

    /** set with $guardOn on a CLEAN install: then every DROP TABLE of the migrate run is checked too (an upgrade is refused at the plan) */
    private static bool $guardTables = false;

    /** tables whose rows were verified in a durable archive before a reviewed migration drop */
    private static array $guardAllowedTables = [];

    /** @var array<string,true> "table.column" the migrate run of this step may drop although it holds data (an ALLOWED_OWNER_MOVED_DROPS entry of this feature's own migrations) */
    private static array $guardAllowedColumns = [];

    /** the tables the hook let go because they held nothing (read from the statement): the base-table net does not report them as lost */
    private static array $droppedEmpty = [];

    /** the tables of the default database when a clean install's migrate starts: a table that is not among them was made by this very run, and the rows in it are the feature's own seed */
    private static array $tablesBefore = [];

    /** @return array<string,true> */
    private static function baseTableNames(): array
    {
        $out = [];
        foreach (DB::select("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'") as $row) {
            $out[strtolower((string) array_values((array) $row)[0])] = true;
        }

        return $out;
    }


    private static ?\WeakMap $guardHooked = null;

    /**
     * Does the column hold data? A numeric column is empty when null or zero; any other column (text, json, date...) only when null or ''.
     * The names come from the schema or from the statement about to run, never from reading the migration.
     */
    public static function columnHolds(string $table, string $col, ?\Illuminate\Database\Connection $on = null): bool
    {
        $on ??= DB::connection();
        $type = strtolower((string) ($on->selectOne(
            'select data_type as t from information_schema.columns where table_schema = database() and table_name = ? and column_name = ?',
            [$table, $col]
        )->t ?? ''));
        $numeric = in_array($type, ['tinyint', 'smallint', 'mediumint', 'int', 'integer', 'bigint', 'decimal', 'numeric', 'float', 'double', 'real'], true);
        $q = $on->table($table)->whereNotNull($col);

        return ($numeric ? $q->where($col, '<>', 0) : $q->where($col, '<>', ''))->exists();
    }

    /**
     * The real guard of a cleared column drop: every ALTER TABLE ... DROP `col` on a guarded table is read from the statement that is about to
     * run (a column name built at run time is seen as what it is) and stops the migration BEFORE anything is lost when the column holds data.
     */
    private static function hookDropGuard(): void
    {
        foreach (DB::getConnections() as $connection) {
            self::hookConnection($connection);
        }
        // a connection opened later (a migration may open any it likes) is hooked the moment it exists
        $events = app('events');
        self::$guardListening ??= new \WeakMap();
        if (! isset(self::$guardListening[$events])) {
            self::$guardListening[$events] = true;
            $events->listen(\Illuminate\Database\Events\ConnectionEstablished::class, fn ($e) => self::hookConnection($e->connection));
        }
        self::hookConnection(DB::connection());
    }

    private static ?\WeakMap $guardListening = null;

    private static function hookConnection(\Illuminate\Database\Connection $connection): void
    {
        self::$guardHooked ??= new \WeakMap();
        if (isset(self::$guardHooked[$connection])) {
            return;
        }
        self::$guardHooked[$connection] = true;
        $connection->beforeExecuting(function (string $query) use ($connection): void {
            if (self::$guardOn && self::$guardTables
                && preg_match('/^\s*drop\s+(?:temporary\s+)?table\s+(?:if\s+exists\s+)?(.+?)(?:\s+(?:restrict|cascade))?\s*;?\s*$/is', $query, $d)) {
                foreach (explode(',', $d[1]) as $name) {
                    $name = trim($name);
                    $name = trim(str_contains($name, '.') ? substr($name, strrpos($name, '.') + 1) : $name, '` ');
                    if ($name === '') {
                        continue;
                    }
                    $madeByThisRun = $connection->getDatabaseName() === DB::connection()->getDatabaseName() && ! isset(self::$tablesBefore[strtolower($name)]);
                    if (! $madeByThisRun && ! isset(self::$guardAllowedTables[strtolower($name)]) && $connection->getSchemaBuilder()->hasTable($name)
                        && $connection->table($name)->exists()) {
                        throw new FeatureInstallRefused("destructive migration - table {$name} holds rows and was about to be dropped; nothing was dropped");
                    }
                    self::$droppedEmpty[] = strtolower($name);
                }
            }
            if (! self::$guardOn || ! preg_match('/^\s*alter\s+table\s+`?([A-Za-z0-9_]+)`?\s/i', $query, $t)) {
                return;
            }
            if (preg_match_all('/\bdrop\s+(?!(?:index|key|foreign|primary|constraint|check|partition)\b)(?:column\s+)?(?:if\s+exists\s+)?(?:`([^`]+)`|([A-Za-z0-9_]+))/i', $query, $m, PREG_SET_ORDER)) {
                foreach ($m as $set) {
                    $col = ($set[1] ?? '') !== '' ? $set[1] : ($set[2] ?? '');
                    if (isset(self::$guardAllowedColumns[strtolower($t[1]) . '.' . strtolower($col)])) {
                        continue;   // a named, owner-moved drop whose migration saves the values first
                    }
                    if ($connection->getSchemaBuilder()->hasColumn($t[1], $col) && self::columnHolds($t[1], $col, $connection)) {
                        throw new FeatureInstallRefused("destructive migration - {$t[1]}.{$col} holds data and was about to be dropped; nothing was dropped");
                    }
                }
            }
        });
    }

    /** @return string[] */
    private function declaredDmlTables(array $manifest): array
    {
        $out = [];
        foreach ((array) ($manifest['slots']['data']['alters'] ?? []) as $a) {
            if (is_array($a) && ($a['kind'] ?? null) === 'dml' && is_string($a['table'] ?? null)) {
                $out[] = $a['table'];
            }
        }

        return $out;
    }

    /** @return array<string,bool> "table|kind" => true for every non-dml alteration the manifest declares */
    private function declaredAlters(array $manifest): array
    {
        $out = [];
        foreach ((array) ($manifest['slots']['data']['alters'] ?? []) as $a) {
            if (is_array($a) && is_string($a['table'] ?? null) && is_string($a['kind'] ?? null)) {
                $out[strtolower($a['table']) . '|' . $a['kind']] = true;
            }
        }

        return $out;
    }

    /**
     * Every statement that defines a table outside the feature (SHOW CREATE TABLE, one line per column / key /
     * constraint) plus the triggers. A feature may ADD to these; it may never lose or alter a line that was there.
     *
     * @return array<string,string[]>
     */
    private function snapshot(string $slug, array $manifest): array
    {
        $own = array_merge(array_map('strtolower', (array) ($manifest['slots']['data']['tables'] ?? [])), $this->createdByOwnMigrations($slug, $manifest));
        $out = [];
        $rows = DB::select("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'");
        foreach ($rows as $row) {
            $table = (string) array_values((array) $row)[0];
            $lower = strtolower($table);
            if (str_starts_with($lower, "f_{$slug}__") || in_array($lower, $own, true)) {
                continue;
            }
            $create = (array) DB::selectOne('SHOW CREATE TABLE `' . str_replace('`', '``', $table) . '`');
            $sql = (string) ($create['Create Table'] ?? array_values($create)[1] ?? '');
            $sql = (string) preg_replace('/ AUTO_INCREMENT=\d+/', '', $sql);
            $lines = [];
            foreach (explode("\n", $sql) as $line) {
                $line = rtrim(trim($line), ',');
                if ($line !== '' && ! str_starts_with($line, 'CREATE TABLE')) {
                    // a column of users / user_settings the feature owns (its Database/users-columns.json, user-settings-columns.json) is the feature's to add or convert
                    if (($lower === 'users' || $lower === 'user_settings') && $this->isOwnUsersColumn($slug, $line, $lower)) {
                        continue;
                    }
                    $lines[] = $line;
                }
            }
            $out[$lower] = $lines;
        }
        $triggers = [];
        foreach (DB::select('SELECT trigger_name AS n, event_object_table AS t, action_timing AS a, event_manipulation AS e, action_statement AS s FROM information_schema.triggers WHERE trigger_schema = DATABASE()') as $r) {
            $triggers[] = strtolower("{$r->n}|{$r->t}|{$r->a}|{$r->e}|") . $r->s;
        }
        $out['@triggers'] = $triggers;

        return $out;
    }

    /**
     * A column of users the feature renames (Database/users-columns.json: "renamed_from": "<old name>" on the new column) ends up under its new
     * name, so the old name is the feature's own while the rename runs. The old name is never one of the base's or another feature's columns.
     *
     * @return array<string,string> new name => old name
     */
    private function renamedUsersColumns(string $slug): array
    {
        $dir = $this->disk()[$slug]['dir'] ?? null;
        if ($dir === null) {
            return [];
        }
        $read = fn (string $path): array => (array) (json_decode((string) @file_get_contents($path), true)['columns'] ?? []);
        $taken = array_keys($read(base_path('database/schema/users-columns.json')));
        foreach (glob($this->modulesPath . '/*/Database/users-columns.json') ?: [] as $f) {
            if (basename(dirname($f, 2)) !== $dir) {
                $taken = array_merge($taken, array_keys($read($f)));
            }
        }
        $out = [];
        foreach ($read($this->modulesPath . '/' . $dir . '/Database/users-columns.json') as $new => $def) {
            $old = is_array($def) ? ($def['renamed_from'] ?? null) : null;
            if (is_string($old) && $old !== '' && $old !== $new && ! in_array($old, $taken, true)) {
                $out[$new] = $old;
            }
        }

        return $out;
    }

    /**
     * Taken before the feature's migrations run: a rename that is still to happen is a declared one whose old column is on users and whose new column is
     * not (a server that has both, or only the new one, has nothing to rename: the old name stays under the guard). For each: the count of the old
     * column's values and a checksum of them, which the new column must carry afterwards.
     *
     * @return array<string,array{old:string,count:int,sum:string}> new name => the old column and what it holds
     */
    private function renamedUsersColumnsBefore(string $slug): array
    {
        $out = [];
        foreach ($this->renamedUsersColumns($slug) as $new => $old) {
            if (Schema::hasColumn('users', $old) && ! Schema::hasColumn('users', $new)) {
                $out[$new] = ['old' => $old] + $this->usersColumnDigest($old);
            }
        }
        $this->liveRenames[$slug] = array_map(fn (array $r): string => $r['old'], $out);

        return $out;
    }

    /** @return array{count:int,sum:string} */
    private function usersColumnDigest(string $column): array
    {
        $c = '`' . str_replace('`', '``', $column) . '`';
        $r = DB::selectOne("SELECT /*+ MAX_EXECUTION_TIME(60000) */ COUNT({$c}) AS n, COALESCE(SUM(CRC32(CAST({$c} AS CHAR))), 0) AS s FROM `users`");

        return ['count' => (int) $r->n, 'sum' => (string) $r->s];
    }

    /**
     * After the migrations: the old column of a declared rename is not the base's to guard only while a new column took its place with every value the
     * old one held (same count, same checksum). An old column gone and no new one, or a new one that holds less or other values, is a loss.
     *
     * @param array<string,array{old:string,count:int,sum:string}> $had
     * @return string[]
     */
    private function lostRenamedUsersColumns(string $slug, array $had): array
    {
        unset($this->liveRenames[$slug]);
        $out = [];
        foreach ($had as $new => $h) {
            $old = $h['old'];
            if (! Schema::hasColumn('users', $new)) {
                if (! Schema::hasColumn('users', $old)) {
                    $out[] = "users: lost `{$old}` (declared renamed to `{$new}`, which is not there)";
                }

                continue;
            }
            $now = $this->usersColumnDigest($new);
            if ($now['count'] !== $h['count'] || $now['sum'] !== $h['sum']) {
                $out[] = "users: `{$old}` -> `{$new}` did not carry the values over (before: {$h['count']} values, checksum {$h['sum']}; after: {$now['count']} values, checksum {$now['sum']})";
            }
        }

        return $out;
    }

    /**
     * True when $line of SHOW CREATE TABLE $table (users, or user_settings) defines a column that $slug owns:
     *  - it is in the feature's Database/<table>-columns.json, or
     *  - the feature's own legacy_migrations drop it by name (so the line may leave the file in the same release as the drop)
     * and in both cases it is not a column of the base (database/schema) nor one another feature registers.
     */
    private function isOwnUsersColumn(string $slug, string $line, string $table = 'users'): bool
    {
        static $owned = [];
        $file = $table === 'user_settings' ? 'user-settings-columns.json' : 'users-columns.json';
        $key = $this->modulesPath . '|' . $slug . '|' . $file;
        if (! isset($owned[$key])) {
            $dir = $this->disk()[$slug]['dir'] ?? null;
            $read = fn (string $path): array => array_keys((array) (json_decode((string) @file_get_contents($path), true)['columns'] ?? []));
            $mine = $dir === null ? [] : $read($this->modulesPath . '/' . $dir . '/Database/' . $file);
            if ($dir !== null) {
                $mine = array_merge($mine, $this->droppedByLegacyMigrations($slug, $dir, $table));
            }
            $others = [];
            foreach (glob($this->modulesPath . '/*/Database/' . $file) ?: [] as $f) {
                if (basename(dirname($f, 2)) !== $dir) {
                    $others = array_merge($others, $read($f));
                }
            }
            // a column of the base stays the base's, whatever a feature's file or migration says; so does another feature's
            // the old name of a declared rename is the feature's only while that rename is running (liveRenames), never because a legacy migration drops it
            $renamedAway = $table === 'users' ? array_values($this->renamedUsersColumns($slug)) : [];
            $owned[$key] = array_map('strtolower', array_values(array_diff($mine, $read(base_path('database/schema/' . $file)), $others, $renamedAway)));
        }

        return preg_match('/^`([^`]+)`/', $line, $m) === 1
            && (in_array(strtolower($m[1]), $owned[$key], true) || ($table === 'users' && in_array(strtolower($m[1]), array_map('strtolower', $this->liveRenames[$slug] ?? []), true)));
    }

    /** @return string[] column names the feature's legacy_migrations drop from $table (dropColumn('x') / dropColumn(['x','y']) / DROP COLUMN `x`) */
    private function droppedByLegacyMigrations(string $slug, string $dir, string $table): array
    {
        $out = [];
        $listed = (array) ($this->disk()[$slug]['manifest']['slots']['data']['legacy_migrations'] ?? []);
        foreach ($listed as $name) {
            $src = (string) @file_get_contents($this->modulesPath . '/' . $dir . '/Database/Migrations/' . preg_replace('/\.php$/', '', (string) $name) . '.php');
            if ($src === '' || ! str_contains($src, "'{$table}'") && ! str_contains($src, "`{$table}`") && ! str_contains($src, "\"{$table}\"")) {
                continue;
            }
            if (preg_match_all('/dropColumn\(\s*(\[[^\]]*\]|\x27[^\x27]*\x27|"[^"]*")/', $src, $m)) {
                foreach ($m[1] as $arg) {
                    preg_match_all('/[\x27"]([A-Za-z0-9_]+)[\x27"]/', $arg, $n);
                    $out = array_merge($out, $n[1]);
                }
            }
            if (preg_match_all('/DROP\s+COLUMN\s+(?:IF\s+EXISTS\s+)?`?([A-Za-z0-9_]+)`?/i', $src, $m)) {
                $out = array_merge($out, $m[1]);
            }
        }

        return $out;
    }

    /**
     * What a feature may do to a table that is not its own: add a column that is NULL or has a DEFAULT, add a
     * plain (non-unique) index. Everything else - a NOT NULL column without a default, UNIQUE/PRIMARY, a foreign
     * key, a CHECK, a trigger, or anything that existed and is now gone or different - stops the install unless
     * the manifest declares it in slots.data.alters ({table, kind, reason}).
     *
     * @param array<string,string[]> $before
     * @param array<string,string[]> $after
     * @param array<string,bool> $declared "table|kind" => true
     * @return string[]
     */
    private function baseChanges(array $before, array $after, array $declared, string $slug, array $own, array $retired = [], array $droppedTables = [], array $safeChangedColumns = []): array
    {
        $out = [];
        foreach ($before as $table => $lines) {
            if ($table !== '@triggers' && ! isset($after[$table])) {
                if (in_array($table, $droppedTables, true)) {
                    continue; // a table of a clean install's migration that held nothing when the plan read it (and the hook read it again before the drop)
                }
                $out[] = "table {$table} disappeared";
                continue;
            }
            foreach (array_diff($lines, $after[$table] ?? []) as $lost) {
                if ($table !== '@triggers' && $this->isReviewedWidenedColumnChange($table, $lost, $after[$table] ?? [], $safeChangedColumns)) {
                    continue;
                }
                if ($table !== '@triggers' && self::lineOfRetiredColumn($lost, self::columnsGone($after[$table] ?? [], $retired[$table] ?? []))) {
                    continue;
                }
                $out[] = ($table === '@triggers' ? 'trigger' : $table) . ": lost or changed `{$lost}`";
            }
        }
        foreach ($after as $table => $lines) {
            if ($table !== '@triggers' && ! isset($before[$table])) {
                continue; // a table that did not exist before is the feature's own (or caught by feature:validate's naming rules)
            }
            foreach (array_diff($lines, $before[$table] ?? []) as $added) {
                if ($table === '@triggers') {
                    $on = explode('|', $added, 3)[1] ?? '';
                    $kind = 'trigger';
                    $label = $on;
                    if (str_starts_with($on, "f_{$slug}__") || in_array($on, $own, true)) {
                        continue;
                    }
                } else {
                    $kind = $this->addedKind($added);
                    $label = $table;
                }
                if ($kind !== null && ! isset($declared["{$label}|{$kind}"])) {
                    $out[] = "{$label}: added {$kind} `{$added}` is not allowed on a base table (declare it in slots.data.alters)";
                }
            }
        }

        return $out;
    }

    /** Exact, signed legacy wallet migration whose tables are archived before it drops them. */
    private function reviewedWalletArchiveMigration(string $slug, string $name, string $src): bool
    {
        if (! $this->isSignedFirstParty($slug) || $slug !== 'wallet' || $name !== '2026_11_14_200000_drop_the_core_wallets_tables') {
            return false;
        }
        $up = MigrationScanner::upSource($src);

        // MENU_URIS and PERMISSIONS are class constants outside up(); inspect the full signed
        // migration for those reviewed identifiers, while keeping the actual drops tied to up().
        return str_contains($up, "Schema::dropIfExists('core_wallet_transactions')")
            && str_contains($up, "Schema::dropIfExists('core_wallets')")
            && str_contains($src, "core-wallet-transactions")
            && str_contains($src, "browse-app-wallet")
            && str_contains($src, "admin_role_permissions");
    }

    /** Archive the current rows before the signed legacy migration drops the original tables. */
    private function archiveWalletTablesBeforeRetirement(string $slug, array $migrations): array
    {
        $name = '2026_11_14_200000_drop_the_core_wallets_tables';
        if (! in_array($name, $migrations, true)) {
            return [];
        }
        $dir = $this->disk()[$slug]['dir'] ?? null;
        if ($slug !== 'wallet' || $dir === null || ! $this->isSignedFirstParty($slug)) {
            throw new FeatureInstallRefused('Refusing to archive wallet tables from an unsigned module.');
        }
        $src = (string) file_get_contents($this->modulesPath . '/' . $dir . '/Database/Migrations/' . $name . '.php');
        if (! $this->reviewedWalletArchiveMigration($slug, $name, $src)) {
            throw new FeatureInstallRefused('The legacy wallet migration does not match the reviewed archive-safe source.');
        }

        $archived = [];
        foreach ([
            'core_wallet_transactions' => 'f_wallet__core_wallet_transactions_archive',
            'core_wallets' => 'f_wallet__core_wallets_archive',
        ] as $table => $archive) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            if (! Schema::hasTable($archive)) {
                DB::statement('CREATE TABLE ' . DB::getQueryGrammar()->wrapTable($archive) . ' LIKE ' . DB::getQueryGrammar()->wrapTable($table));
            }
            DB::statement('REPLACE INTO ' . DB::getQueryGrammar()->wrapTable($archive) . ' SELECT * FROM ' . DB::getQueryGrammar()->wrapTable($table));
            $missing = DB::table($table . ' as source')
                ->leftJoin($archive . ' as archive', 'archive.id', '=', 'source.id')
                ->whereNull('archive.id')
                ->exists();
            if ($missing || DB::table($archive)->count() < DB::table($table)->count()) {
                throw new FeatureInstallRefused("Could not verify a complete archive of {$table}; nothing may be dropped.");
            }
            $archived[] = $table;
        }

        return $archived;
    }

    /**
     * Only the two reviewed VoiceRooms migrations widen existing numeric columns. This exception is tied
     * to the signed first-party module and exact migration filenames.
     */
    private function reviewedSafeWideningMigration(string $slug, string $name, string $src): bool
    {
        if (! $this->isSignedFirstParty($slug)) {
            return false;
        }
        $up = MigrationScanner::upSource($src);
        if ($slug === 'voice_rooms' && $name === '2026_11_16_130000_widen_room_amounts_to_bigint') {
            return str_contains($up, "Schema::hasTable('rooms')")
                && str_contains($up, "Schema::hasColumn('rooms', 'exp')")
                && str_contains($up, "Schema::hasColumn('rooms', 'total_game_coins')")
                && str_contains($up, "bigInteger('exp')->nullable()->change()")
                && str_contains($up, "bigInteger('total_game_coins')->default(0)->change()")
                && str_contains($up, "Schema::hasTable('room_private_messages')")
                && str_contains($up, "Schema::hasColumn('room_private_messages', 'price')")
                && str_contains($up, "bigInteger('price')->nullable()->change()")
                && str_contains($up, "insertUsing(['id', 'exp', 'total_game_coins']")
                && str_contains($up, "insertUsing(['id', 'price']");
        }
        if ($slug === 'voice_rooms' && $name === '2026_11_16_140000_live_times_hours_hold_five_decimals') {
            return str_contains($up, "Schema::hasTable('live_times')")
                && str_contains($up, "Schema::hasColumn('live_times', 'hours')")
                && str_contains($up, "decimal('hours', 12, 5)->nullable()->change()");
        }

        return false;
    }

    /** @return array<string,string[]> only columns changed by an exact, signed, reviewed widening migration */
    private function safeWidenedColumns(string $slug, array $migrations): array
    {
        if (! $this->isSignedFirstParty($slug)) {
            return [];
        }
        $out = [];
        if ($slug === 'voice_rooms' && in_array('2026_11_16_130000_widen_room_amounts_to_bigint', $migrations, true)) {
            $out['rooms'] = ['exp', 'total_game_coins'];
            $out['room_private_messages'] = ['price'];
        }
        if ($slug === 'voice_rooms' && in_array('2026_11_16_140000_live_times_hours_hold_five_decimals', $migrations, true)) {
            $out['live_times'] = ['hours'];
        }

        return $out;
    }

    /** Confirm that a changed column is precisely the reviewed larger type, never a drop or narrowing. */
    private function isReviewedWidenedColumnChange(string $table, string $beforeLine, array $afterLines, array $allowed): bool
    {
        if (! preg_match('/^\s*\x60([^\x60]+)\x60\s+(.+)$/', $beforeLine, $old)) {
            return false;
        }
        $column = strtolower($old[1]);
        if (! in_array($column, array_map('strtolower', $allowed[strtolower($table)] ?? []), true)) {
            return false;
        }
        $newLine = null;
        foreach ($afterLines as $line) {
            if (preg_match('/^\s*\x60' . preg_quote($column, '/') . '\x60\s+(.+)$/i', $line, $new)) {
                $newLine = strtolower($new[1]);
                break;
            }
        }
        if ($newLine === null) {
            return false;
        }
        $oldDef = strtolower($old[2]);
        if (strtolower($table) === 'live_times' && $column === 'hours') {
            return preg_match('/^decimal\(10,2\)(?:\s|$)/', $oldDef) === 1
                && preg_match('/^decimal\(12,5\)(?:\s|$)/', $newLine) === 1;
        }

        return in_array(strtolower($table), ['rooms', 'room_private_messages'], true)
            && preg_match('/^(?:tinyint|smallint|mediumint|int|integer)\b/', $oldDef) === 1
            && preg_match('/^bigint\b/', $newLine) === 1;
    }

    /**
     * Tables the feature's OWN migrations create by name (Schema::create('x')) and the ones it lists in slots.data.grandfathered: the feature's, even when a later
     * migration of the same feature drops them again (a Meow database still holds the old ones). Only for the signed first-party build of
     * the slug, and never a table of the baseline schema (database/schema): those are the base's whatever a feature's migration says.
     *
     * @return string[]
     */
    private function createdByOwnMigrations(string $slug, array $manifest = []): array
    {
        if (! $this->isSignedFirstParty($slug)) {
            return [];
        }
        $dir = $this->disk()[$slug]['dir'];
        $baseline = $this->baselineTables();
        $out = [];
        // slots.data.grandfathered: the tables an old migration of this feature created that are not named f_<slug>__ (the contract makes every created table listed in one of the two)
        foreach ((array) ($manifest['slots']['data']['grandfathered'] ?? []) as $t) {
            if (is_string($t) && ! str_contains($t, '.') && ! isset($baseline[strtolower($t)])) {
                $out[strtolower($t)] = strtolower($t);
            }
        }
        foreach (glob($this->modulesPath . '/' . $dir . '/Database/Migrations/*.php') ?: [] as $file) {
            // a table made by the schema builder (Schema::create('x')) or by a raw CREATE TABLE statement
            $src = (string) file_get_contents($file);
            $found = [];
            if (preg_match_all('/(?:Schema::|->)create\(\s*[\x27"]([A-Za-z][A-Za-z0-9_]*)[\x27"]/', $src, $m)) {
                $found = $m[1];
            }
            if (preg_match_all('/\bCREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?([A-Za-z][A-Za-z0-9_]*)`?/i', $src, $m)) {
                $found = array_merge($found, $m[1]);
            }
            foreach ($found as $t) {
                $t = strtolower($t);
                if (! isset($baseline[$t])) {
                    $out[$t] = $t;
                }
            }
        }

        return array_values($out);
    }

    /**
     * slots.data.alters entries of kind retired_column {table, column}: a column the feature's own migrations add and later drop (with its key and foreign key).
     * Honoured only for the signed first-party build, and never for a column of the baseline schema.
     *
     * @return array<string,string[]> table => columns
     */
    private function retiredColumns(string $slug, array $manifest): array
    {
        $out = [];
        if (! $this->isSignedFirstParty($slug)) {
            return $out;
        }
        foreach ((array) ($manifest['slots']['data']['alters'] ?? []) as $a) {
            if (is_array($a) && ($a['kind'] ?? null) === 'retired_column' && is_string($a['table'] ?? null) && is_string($a['column'] ?? null)
                && ! $this->baselineHasColumn($a['table'], $a['column']) && $this->addedByOwnMigrations($slug, $a['table'], $a['column'])) {
                $out[strtolower($a['table'])][] = strtolower($a['column']);
            }
        }

        return $out;
    }

    /**
     * the declared columns that really left the table: a column that is still there (changed, shortened, retyped) is a change of a base table whatever was declared,
     * so the declaration only ever covers a drop
     *
     * @param string[] $afterLines
     * @param string[] $declared
     * @return string[]
     */
    private static function columnsGone(array $afterLines, array $declared): array
    {
        return array_values(array_filter($declared, function (string $col) use ($afterLines): bool {
            foreach ($afterLines as $line) {
                if (stripos($line, '`' . $col . '` ') === 0) {
                    return false;
                }
            }

            return true;
        }));
    }

    /** true when a migration of this feature names the table and adds the column (`$t->xxx('col')` other than a drop, or ADD COLUMN `col`): the feature made it, so it may take it away */
    private function addedByOwnMigrations(string $slug, string $table, string $column): bool
    {
        $dir = $this->disk()[$slug]['dir'] ?? null;
        if ($dir === null) {
            return false;
        }
        $q = preg_quote($column, '/');
        foreach (glob($this->modulesPath . '/' . $dir . '/Database/Migrations/*.php') ?: [] as $file) {
            $src = (string) file_get_contents($file);
            if (! preg_match('/[\x27"`]' . preg_quote($table, '/') . '[\x27"`]/', $src)) {
                continue;
            }
            if (preg_match('/->(?!drop|index|unique|foreign|primary|spatialIndex|fullText|rename)[A-Za-z]+\(\s*[\x27"]' . $q . '[\x27"]/', $src) || preg_match('/\bADD\s+(?:COLUMN\s+)?`?' . $q . '`?\s/i', $src)) {
                return true;
            }
        }

        return false;
    }

    /** the line of SHOW CREATE TABLE that defines the column, a key on it alone, or the foreign key on it alone */
    private static function lineOfRetiredColumn(string $line, array $columns): bool
    {
        foreach ($columns as $col) {
            $q = preg_quote($col, '/');
            if (preg_match('/^`' . $q . '` /i', $line)
                || preg_match('/^(?:UNIQUE )?KEY `[^`]+` \(`' . $q . '`(?:\(\d+\))?\)$/i', $line)
                || preg_match('/^CONSTRAINT `[^`]+` FOREIGN KEY \(`' . $q . '`\) REFERENCES /i', $line)) {
                return true;
            }
        }

        return false;
    }

    private function isSignedFirstParty(string $slug): bool
    {
        $dir = $this->disk()[$slug]['dir'] ?? null;
        $catalogue = $this->catalogue ?? FirstPartyCatalogue::default();

        return $dir !== null && $catalogue->entry($slug) !== null && $catalogue->problemInFull($slug, $this->modulesPath . '/' . $dir) === null;
    }

    /** @return array<string,string> table => the body of its CREATE TABLE in the baseline schema */
    private function baselineStatements(): array
    {
        static $by = null;
        if ($by === null) {
            $by = [];
            $sql = (string) @file_get_contents(base_path('database/schema/mysql-schema.sql'));
            if (preg_match_all('/CREATE TABLE `([^`]+)` \((.*?)\n\)[^;]*;/s', $sql, $m, PREG_SET_ORDER)) {
                foreach ($m as $x) {
                    $by[strtolower($x[1])] = $x[2];
                }
            }
        }

        return $by;
    }

    /** @return array<string,true> */
    private function baselineTables(): array
    {
        return array_fill_keys(array_keys($this->baselineStatements()), true);
    }

    private function baselineHasColumn(string $table, string $column): bool
    {
        $st = $this->baselineStatements()[strtolower($table)] ?? null;

        return $st !== null && preg_match('/^\s*`' . preg_quote($column, '/') . '` /mi', $st) === 1;
    }

    /** null = a harmless addition; otherwise the kind of addition that needs an explicit declaration */
    private function addedKind(string $line): ?string
    {
        $u = strtoupper($line);
        if (str_starts_with($u, 'PRIMARY KEY') || str_starts_with($u, 'UNIQUE KEY')) {
            return 'unique_key';
        }
        if (str_starts_with($u, 'CONSTRAINT')) {
            return str_contains($u, 'FOREIGN KEY') ? 'foreign_key' : 'check';
        }
        if (str_starts_with($u, 'CHECK')) {
            return 'check';
        }
        if (str_starts_with($u, 'KEY ') || str_starts_with($u, 'FULLTEXT KEY') || str_starts_with($u, 'SPATIAL KEY')) {
            return null;
        }
        if (str_starts_with($line, '`')) {
            // a COMMENT '... DEFAULT ...' must not count as a default: look at the definition without quoted text
            $def = strtoupper((string) preg_replace('/\'(?:[^\'\\\\]|\\\\.|\'\')*\'|"(?:[^"\\\\]|\\\\.)*"/', "''", $line));

            return str_contains($def, ' NOT NULL') && ! str_contains($def, ' DEFAULT ') && ! str_contains($def, 'AUTO_INCREMENT') ? 'not_null_column' : null;
        }

        return 'other';
    }
}

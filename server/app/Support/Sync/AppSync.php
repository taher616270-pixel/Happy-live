<?php

declare(strict_types=1);

namespace App\Support\Sync;

use App\Console\Commands\FeatureUpgrade;
use App\Features\FeatureInstaller;
use App\Features\FeatureRegistry;
use App\Features\FeaturesNotUpgraded;
use App\Features\ModulesPath;
use App\Support\I18n\TranslatableRegistry;
use App\Support\I18n\TranslationImporter;
use App\Support\I18n\TranslationStats;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * What an update has to bring into the database besides its migrations: the rows and texts that live in code (the sidebar, the
 * permission tree, the app switches, the settings defaults, the notification and legal texts, every enabled feature's seeders and
 * panel rows, the translation keys). Without it a server that is updated keeps the old sidebar and an empty Translations screen,
 * because `db:seed` is only run at the first install.
 *
 * Idempotent, and it never overwrites what an admin changed: the seeders add what is missing and retire what the code retired, the
 * translations follow their file only while the value is still marked "file", the panel rows of a feature are insert-if-missing.
 * The admin's own sidebar order is not touched (appgo:sync-menu-order reports and fixes that on request).
 *
 * Runs after `php artisan migrate` on its own (AutoSync) and by hand: `php artisan appgo:sync`.
 */
final class AppSync
{
    /** @var list<string> */
    private array $warnings = [];

    /** @var list<string> */
    private array $failed = [];

    /** @var list<string> why a feature was not upgraded and what to do, in full, for the operator */
    private array $reasons = [];

    /** @var list<string> a feature the update left as it is because one it needs is not on disk, and what to do: told to the operator, not a failure */
    private array $skipped = [];

    /**
     * @param  callable(string):void|null  $say  one line per step
     * @return array{ok: bool, failed: list<string>, warnings: list<string>, reasons: list<string>, skipped: list<string>}
     */
    public function run(?callable $say = null, bool $force = false): array
    {
        $say ??= static function (string $line): void {};
        $this->warnings = [];
        $this->failed = [];
        $this->reasons = [];
        $this->skipped = [];

        $this->step('seeders (menu, permissions, defaults, enabled features)', $say, function (): void {
            $exit = Artisan::call('db:seed', ['--class' => \Database\Seeders\UpdateSyncSeeder::class, '--force' => true]);
            if ($exit !== 0) {
                throw new \RuntimeException(trim(Artisan::output()));
            }
        });

        $this->step('panel rows of the installed features', $say, $this->panelRows(...));

        $this->step('translation keys', $say, function () use ($force): void {
            $this->translations($force);
        });

        $this->step('feature registry', $say, function (): void {
            FeatureRegistry::make()->refresh();
            \App\Admin\Support\BasePermissions::forgetOwners();
        });

        return ['ok' => $this->failed === [], 'failed' => $this->failed, 'warnings' => $this->warnings, 'reasons' => $this->reasons, 'skipped' => $this->skipped];
    }

    private function panelRows(): void
    {
        $exit = Artisan::call('feature:upgrade', ['--all' => true, '--apply' => true], $out = new BufferedOutput());
        foreach (app(FeatureInstaller::class, [
            'modulesPath' => ModulesPath::get(),
            'statusesFile' => (string) config('modules.activators.file.statuses-file', base_path('modules_statuses.json')),
        ])->missingRequirements() as $slug => $why) {
            $this->skipped[] = 'Skipped: ' . $why;
            Log::warning('appgo.sync.feature_skipped', ['feature' => $slug, 'why' => $why]);
        }
        if ($exit !== 0) {
            $text = trim($out->fetch());
            $from = strrpos($text, FeatureUpgrade::NOT_UPGRADED);

            throw new FeaturesNotUpgraded($from === false ? $text : substr($text, $from));
        }
    }

    /** Insert what is new, rewrite a value that still follows its file, retire the key that left the code; an admin's text stays. */
    private function translations(bool $force): void
    {
        $importer = TranslationImporter::forApp();

        $this->warnIfRetireBlocked($importer->importFiles(false, refresh: true, force: $force), 'language files');

        $this->warnIfRetireBlocked($importer->importOwnedAppAssets(false, refresh: true, force: $force), 'app texts');

        TranslatableRegistry::backfill();
        TranslationStats::recompute();
    }

    /** @param array<string, mixed> $report */
    private function warnIfRetireBlocked(array $report, string $what): void
    {
        if (($report['rejected'] ?? []) !== []) {
            $names = array_map(fn ($r) => sprintf('%s/%s/%s (%s)', $r['feature'], $r['language'], $r['key'], implode(',', $r['reasons'])), $report['rejected']);
            $this->warnings[] = sprintf('translations (%s): %d text(s) refused by the content rule and NOT stored, so the user sees the source language for them: %s', $what, count($names), implode('; ', $names));
        }
        if (($report['retire_blocked'] ?? null) !== null) {
            $this->warnings[] = sprintf(
                'translations (%s): %d of %d active keys are no longer in the code, which is more than a fifth, so none were retired (a guard against a truncated source). New and changed texts were still applied. If the removal is intended (keys moved to a feature or dropped), run `php artisan appgo:sync --force`; `php artisan i18n:sync --dry-run` shows the list.',
                $what,
                $report['retire_blocked']['would_retire'],
                $report['retire_blocked']['active'],
            );
        }
    }

    private function step(string $name, callable $say, callable $do): void
    {
        $say("sync: {$name}");
        try {
            $do();
        } catch (FeaturesNotUpgraded $e) {
            $this->failed[] = $name;
            $this->reasons[] = $e->getMessage();
            Log::critical('appgo.sync.step_failed', ['step' => $name, 'error' => $e->getMessage()]);
            $say("sync: FAILED {$name} (the reason is at the end)");
        } catch (\Throwable $e) {
            $this->failed[] = $name;
            Log::critical('appgo.sync.step_failed', ['step' => $name, 'error' => get_class($e) . ': ' . mb_substr($e->getMessage(), 0, 500)]);
            $say("sync: FAILED {$name}: " . get_class($e) . ' - ' . mb_substr($e->getMessage(), 0, 300));
        }
    }

    /** Whether this database already ran migrations before the current command: an update, not a first install. */
    public static function isExistingInstall(): bool
    {
        try {
            return Schema::hasTable('migrations') && DB::table('migrations')->exists();
        } catch (\Throwable) {
            return false;
        }
    }
}

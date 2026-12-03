<?php

namespace Tests\Concerns;

use App\Classes\AppSetting;

/**
 * Snapshot/restore the REAL on-disk settings store around a test.
 *
 * Why this exists:
 * AppSetting::dataPath() is storage_path('app/settings.json'); public/settings.json
 * is only a legacy read fallback used when the canonical file is absent
 * (AppSetting::getFile()). Two tests backed up and truncated public/settings.json
 * and then wrote through settings()->set(), i.e. they guarded a file the store no
 * longer writes and mutated the one nobody restored:
 *
 *   tests/Feature/VersionNamesAutoAddTest.php
 *   tests/Unit/Http/Controllers/VersionForceUpdateTest.php
 *
 * Two measured consequences:
 *   1. Self-poisoning. test_starts_from_empty_when_no_existing_map asserted
 *      settings()->get('android_version_names') === null; it read leftovers from
 *      an earlier run and failed. 4 of the 11 cases in VersionNamesAutoAddTest
 *      failed for exactly this reason.
 *   2. Cross-CHUNK poisoning through the filesystem, which no RefreshDatabase or
 *      separate PHPUnit process undoes. With storage/app/settings.json absent
 *      (fresh clone / CI), VersionNamesAutoAddTest CREATES it holding only its own
 *      three *_version_names keys, so android_current_version is gone for the rest
 *      of the machine's life. Tests\Feature\ApiContract\ResponseShapeContractTest
 *      #2 ('bootstrap') then fails with "FIELD NULLED: data.app_setting.version
 *      .android_version was number, now null" - a red that is impossible to
 *      reproduce by running that file alone.
 *
 * Guard both paths, and drop the scoped AppSetting instance so the next settings()
 * call re-reads what we just put on disk instead of a memo built before setUp().
 */
trait IsolatesAppSettingsFile
{
    private string $appSettingsCanonicalPath;
    private string $appSettingsLegacyPath;

    /** [path => raw bytes|null] ; null = the file did not exist. */
    private array $appSettingsBackup = [];

    protected function backupAppSettingsFiles(string $seed = '{}'): void
    {
        $this->appSettingsCanonicalPath = AppSetting::dataPath();
        $this->appSettingsLegacyPath    = public_path('settings.json');

        foreach ([$this->appSettingsCanonicalPath, $this->appSettingsLegacyPath] as $path) {
            $this->appSettingsBackup[$path] = is_file($path) ? file_get_contents($path) : null;
        }

        // The legacy path must be gone, not emptied: getFile() only falls back to
        // it when the canonical file is missing, and an empty file there would
        // hide a regression in that fallback rather than isolate the test.
        if (is_file($this->appSettingsLegacyPath)) {
            unlink($this->appSettingsLegacyPath);
        }

        if (!is_dir(dirname($this->appSettingsCanonicalPath))) {
            mkdir(dirname($this->appSettingsCanonicalPath), 0777, true);
        }

        file_put_contents($this->appSettingsCanonicalPath, $seed);

        $this->forgetAppSettingInstance();
    }

    protected function restoreAppSettingsFiles(): void
    {
        foreach ($this->appSettingsBackup as $path => $original) {
            if ($original === null) {
                if (is_file($path)) {
                    unlink($path);
                }
                continue;
            }

            file_put_contents($path, $original);
        }

        $this->appSettingsBackup = [];

        $this->forgetAppSettingInstance();
    }

    /**
     * AppSetting is bound with $app->scoped() (AppServiceProvider:117) and reads
     * the file once in its constructor, so a resolved instance survives our
     * rewrite of the file underneath it.
     */
    private function forgetAppSettingInstance(): void
    {
        if (isset($this->app)) {
            $this->app->forgetInstance(AppSetting::class);
        }
    }
}

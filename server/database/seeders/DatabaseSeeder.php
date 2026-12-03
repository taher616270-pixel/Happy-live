<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     *
     * @return void
     */
    public function run()
    {
        $this->call(self::steps(freshInstall: true));
    }

    /**
     * The seeders of one run, in their order. A fresh install runs all of them; the sync after an update (appgo:sync) leaves out the
     * two that are for a new database only: the first panel account, and the translations' first load (the sync refreshes those
     * itself, so a text that changed in a file follows it and a key that left the code is retired).
     *
     * @return list<class-string>
     */
    public static function steps(bool $freshInstall): array
    {
        return [
            LanguageSeeder::class,
            // what the app sends and when (notification_templates); after the languages, so every language has its text
            NotificationTemplatesSeeder::class,
            DeleteAccountReasonsSeeder::class,
            WhiteLabelSettingsSeeder::class,
            BrandIdentityDefaultsSeeder::class,
            LegalDocumentsDefaultsSeeder::class,
            FeatureFlagsDefaultsSeeder::class,

            // One app_features row per `appFeatureEnable:` slug. A missing row
            // reads as enabled (AppFeatureService::isEnable()), so a slug with no
            // row is a route gated on paper only and a feature the admin has no
            // card to close. The canonical list lives in the seeder and grows with
            // every release that adds a gate, which is why the deploy scripts call
            // it on every deploy rather than relying on the
            // 2026_09_14_120000_seed_missing_gated_app_feature_rows migration --
            // that one is the backfill for the installs that already existed, and a
            // migration runs once, so it can never carry slug N+1.
            // Registered here too so all three entry points (fresh install, -Apply,
            // -Rebuild) agree. Idempotent: matches on the unique slug, inserts what
            // is missing as open, and never writes `status` on an existing row, so
            // a feature an admin closed stays closed.
            AppFeatureSeeder::class,

            // Admin RBAC + sidebar. Order matters: permission types first, then
            // the menu rebuild binds them. Both are idempotent (PermissionType
            // truncates+reseeds; AdminMenuRebuild is marker-guarded), so this is
            // safe to run on every install and re-seed.
            PermissionTypeSeeder::class,
            AdminMenuRebuildSeeder::class,

            // the first panel account (role + `*` + user); only on a database with no panel account, password from the environment or generated
            ...($freshInstall ? [PlatformAdminSeeder::class] : []),

            // every enabled feature's own seeders (feature.json slots.data.seeders, the list feature:install runs), a feature after
            // the features it requires: their settings defaults, catalogues, forms, gateways, event bootstraps and panel rows. The
            // base names none of them: a base installed alone runs none.
            ...\App\Support\Seeding\EnabledFeatureSeeders::list(),

            // The portal roles the enabled features registered (none on a base installed alone).
            // MUST stay after PermissionTypeSeeder: it rebuilds the
            // permission_types pivot these roles sync from, and its closing
            // prune deletes the permissions it lists as retired.
            // Self-verifying — throws if a portal role ends up empty or stale.
            PortalRolesSeeder::class,

            // every text of the base and of the installed features into the Translations screen (after the languages and the features)
            ...($freshInstall ? [TranslationKeysSeeder::class] : []),
        ];
    }
}

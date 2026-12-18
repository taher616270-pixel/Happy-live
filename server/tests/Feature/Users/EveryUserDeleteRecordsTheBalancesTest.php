<?php

declare(strict_types=1);

namespace Tests\Feature\Users;

use PHPUnit\Framework\TestCase;

/**
 * Ratchet for the rule "a deleted account's balances are recorded as the app's profit": every delete of a user or of a panel account (a BD
 * is a row of admin_users) passes through the model, which runs AccountForfeiters inside the delete's transaction (UserObserver; Admin::boot).
 * A delete that skips the model (a query-builder delete, a table delete, raw SQL, deleteQuietly, withoutEvents, an unset dispatcher) skips them and loses
 * the money without a record; a forceDelete outside the known places is a new path nobody has checked. What the transaction and the order do is
 * proved by behaviour in AccountForfeitersTest; this file only closes the doors a test of behaviour cannot see.
 */
final class EveryUserDeleteRecordsTheBalancesTest extends TestCase
{
    /** files that force-delete a User on purpose; each is covered by a runtime test in AccountForfeitersTest */
    private const FORCE_DELETE_FILES = [
        'app/Admin/Actions/SoftDeleteUserAccount.php' => 'the trashed accounts page, path 3',
        'app/Console/Commands/DeleteTrashedUsers.php' => 'the cleanup after the restore period, path 4',
    ];

    private const FORCE_DELETE_OTHER_MODELS = [
        // not users: other models whose own forceDelete is none of this rule
        'app/Models/Language.php', 'app/Support/I18n/LanguageQuery.php', 'app/Support/NullFeatureBuilder.php',
        'Modules/Gifts/Support/Gifts/ReadOnlyBuilder.php', 'Modules/Milestones/Helpers/MilestoneHelper.php',
    ];

    /** the models of the two tables: users, and admin_users (the panel accounts, BDs included) */
    private const MODELS = 'User|Admin|AdminUser|Administrator|AdminAccount';

    private function root(): string
    {
        return dirname(__DIR__, 3);
    }

    /** @return array<string,string> relative path => code with comments and string contents removed */
    private function code(): array
    {
        $out = [];
        $root = $this->root();
        foreach (['app', 'Modules'] as $dir) {
            if ($dir === 'Modules' && ! is_dir("$root/$dir")) {
                continue; // the base alone has no features
            }
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator("$root/$dir", \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                $path = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
                if ($file->getExtension() !== 'php' || preg_match('#(^|/)(Tests|tests|vendor|node_modules)/#', $path)) {
                    continue;
                }
                $out[$path] = self::strip((string) file_get_contents($file->getPathname()));
            }
        }

        return $out;
    }

    /** the code of a PHP source without comments; a string keeps its text (the raw SQL and table names are read from it) */
    private static function strip(string $php): string
    {
        $code = '';
        foreach (token_get_all($php) as $t) {
            if (is_array($t)) {
                if (in_array($t[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                    continue;
                }
                $code .= $t[0] === T_CONSTANT_ENCAPSED_STRING ? "'" . trim($t[1], '\'"') . "'" : $t[1];
            } else {
                $code .= $t;
            }
        }

        return $code;
    }

    /** does this PHP delete users or panel accounts behind the model's back */
    public static function bypasses(string $php): bool
    {
        $code = self::strip($php);
        $models = self::MODELS;
        if (preg_match('/->\s*(?:deleteQuietly|forceDeleteQuietly)\s*\(/', $code)
            || preg_match("/(?<![A-Za-z0-9_])(?:{$models})::(?:withoutEvents|unsetEventDispatcher|flushEventListeners)\b/", $code)
            || preg_match('/\bDELETE\s+FROM\s+`?(?:admin_)?users\b/i', $code)) {
            return true;
        }
        foreach (explode(';', $code) as $statement) {
            $viaModel = preg_match("/(?<![A-Za-z0-9_])(?:{$models})::(?:withTrashed|onlyTrashed|withoutGlobalScopes?|query|where\\w*|whereKey|destroy|forceDestroy|truncate)\\b/", $statement)
                || preg_match("/\\bnew\\s+(?:\\\\?[A-Za-z0-9_\\\\]*\\\\)?(?:{$models})\\b/", $statement)
                || preg_match("/\\bapp\\(\\s*(?:\\\\?[A-Za-z0-9_\\\\]*\\\\)?(?:{$models})::class/", $statement);
            $viaTable = preg_match('/(?:table|from)\s*\(\s*\'(?:admin_)?users\'\s*\)/', $statement);
            $deletes = preg_match('/->\s*(?:delete|forceDelete|truncate|restore)\s*\(/', $statement)
                || preg_match("/(?:{$models})::(?:destroy|forceDestroy|truncate)\\b/", $statement);
            // a delete of one loaded model (find/first, then ->delete()) or of each loaded one goes through the model: fine
            $loaded = preg_match('/->\s*each\b/', $statement)
                || preg_match('/->\s*(?:first|firstOrFail|find|findOrFail)\s*\((?:[^()]|\([^()]*\))*\)\s*->\s*(?:delete|forceDelete|restore)\s*\(/', $statement);
            if (($viaModel || $viaTable) && $deletes && ! $loaded) {
                return true;
            }
        }

        return false;
    }

    public function test_no_user_is_force_deleted_outside_the_known_paths(): void
    {
        $found = [];
        foreach ($this->code() as $path => $code) {
            if (in_array($path, ['app/Models/User.php', 'app/Models/Admin.php'], true) || in_array($path, self::FORCE_DELETE_OTHER_MODELS, true)) {
                continue;
            }
            if (preg_match('/(?:forceDelete|forceDeleteQuietly|forceDestroy)\s*\(/', $code) && ! isset(self::FORCE_DELETE_FILES[$path])) {
                $found[] = $path;
            }
        }
        $this->assertSame([], $found, 'a hard delete of a user is one of the known paths (add a runtime test for the new one in AccountForfeitersTest), or it is not a user and belongs on FORCE_DELETE_OTHER_MODELS');
    }

    public function test_the_known_paths_still_force_delete_a_user_so_the_list_is_not_stale(): void
    {
        $code = $this->code();
        foreach (array_keys(self::FORCE_DELETE_FILES) as $path) {
            $this->assertMatchesRegularExpression('/->forceDelete\s*\(/', $code[$path] ?? '', $path . ' no longer force-deletes: take it off the list');
        }
    }

    public function test_no_code_deletes_users_or_panel_accounts_behind_the_models_back(): void
    {
        $found = [];
        foreach ($this->code() as $path => $code) {
            if (self::bypasses($code)) {
                $found[] = $path;
            }
        }
        $this->assertSame([], $found, 'delete through the model (->delete() on the loaded user/admin): a builder, table or raw delete, deleteQuietly, withoutEvents fire no observer, so the balances go without a record');
    }

    public function test_the_scan_sees_every_way_round_the_model_and_lets_the_model_delete_through(): void
    {
        $caught = [
            'table delete' => '<?php DB::table("users")->where("id",1)->delete();',
            'admin table delete' => '<?php DB::table("admin_users")->where("id",1)->delete();',
            'whereKey delete' => '<?php \App\Models\User::whereKey(1)->delete();',
            'admin where delete' => '<?php \App\Models\Admin::where("id",1)->delete();',
            'query delete' => '<?php User::query()->where("id",1)->delete();',
            'newQuery delete' => '<?php (new User)->newQuery()->where("id",1)->delete();',
            'app class newQuery' => '<?php app(User::class)->newQuery()->delete();',
            'raw delete' => '<?php DB::statement("DELETE FROM users WHERE id=1");',
            'raw admin delete' => '<?php DB::statement("delete from admin_users where id=1");',
            'deleteQuietly' => '<?php $user->deleteQuietly();',
            'forceDeleteQuietly' => '<?php $user->forceDeleteQuietly();',
            'withoutEvents' => '<?php User::withoutEvents(fn () => $user->delete());',
            'admin withoutEvents' => '<?php Admin::withoutEvents(fn () => $a->delete());',
            'unsetEventDispatcher' => '<?php User::unsetEventDispatcher(); $user->delete();',
            'destroy' => '<?php User::destroy([1, 2]);',
            'mass restore' => '<?php User::onlyTrashed()->whereKey(1)->restore();',
        ];
        foreach ($caught as $name => $php) {
            $this->assertTrue(self::bypasses($php), "the scan must catch: $name");
        }
        $allowed = [
            'each delete' => '<?php User::where("x",1)->get()->each->delete();',
            'find then delete' => '<?php User::withTrashed()->find($id)->forceDelete();',
            'findOrFail then delete' => '<?php \App\Models\Admin::withTrashed()->findOrFail($id)->forceDelete();',
            'each fn delete' => '<?php User::where("x",1)->get()->each(fn ($u) => $u->delete());',
            'model delete' => '<?php $user->delete();',
            'model restore' => '<?php $this->trashedUser($id)->restore();',
            'find then restore' => '<?php User::onlyTrashed()->findOrFail($id)->restore();',
            'comment' => '<?php // DB::table("users")->delete();',
            'another table' => '<?php DB::table("families")->where("id",1)->delete();',
            'family users' => '<?php FamilyUser::where("user_id", 1)->delete();',
        ];
        foreach ($allowed as $name => $php) {
            $this->assertFalse(self::bypasses($php), "the scan must let through: $name");
        }
    }

    public function test_the_wiring_that_behaviour_cannot_see_is_in_place(): void
    {
        // the actor of a delete: the app's own is 'self', the nightly cleanup is 'sweep' (an unlabelled delete is the panel's)
        $this->assertStringContainsString("->as('self', (int) \$user->id, fn () => ", (string) file_get_contents($this->root() . '/app/Http/Controllers/Api/V1/UserController.php'));
        $this->assertStringContainsString("->as('sweep', (int) \$item->getKey(), fn () => \$item->forceDelete())", (string) file_get_contents($this->root() . '/app/Console/Commands/DeleteTrashedUsers.php'));
        // a panel account's delete records what the BD holds: observed on both models of admin_users (the REST form deletes through Encore's)
        $provider = (string) file_get_contents($this->root() . '/app/Providers/AppServiceProvider.php');
        $this->assertStringContainsString('\App\Models\Admin::observe(\App\Observers\PanelAccountObserver::class)', $provider);
        $this->assertStringContainsString('\Encore\Admin\Auth\Database\Administrator::observe(\App\Observers\PanelAccountObserver::class)', $provider);
        $this->assertStringContainsString("->run('bd', (int) \$admin->getKey())", (string) file_get_contents($this->root() . '/app/Observers/PanelAccountObserver.php'));
    }
}

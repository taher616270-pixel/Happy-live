<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A charge agency is the platform admin's alone (the regions spec, 2026-11-12): the region and country screens only show them, and the controller
 * refuses every write whatever the grants are. The grants that let a region, a country or their assistants create, edit or switch a charge agency
 * are dead letters on a server that has them, and a role editor still shows them as ticked. This removes ONLY those grants:
 *
 *  - from every role of a position (admin_roles.type, or the slug of the base role, in region / sub_region / country / sub_country), and
 *  - from every account of such a position that holds one directly (admin_user_permissions);
 *
 * the three permissions are `create-shipping-agency`, `edit-shipping-agency` and `switches-switch-shipping-agency`. The permission rows themselves
 * stay (the platform admin's roles use them). Each removed link is first written to `payment_gateways_removed_agency_grants_1112` (kept, never
 * dropped) so a person can put any of them back. No balance, account, ledger row or setting is read or written. Idempotent: a second run finds nothing.
 * down() restores nothing (the grants are a dead letter by the spec).
 */
return new class extends Migration
{
    private const BACKUP = 'payment_gateways_removed_agency_grants_1112';

    private const SLUGS = ['create-shipping-agency', 'edit-shipping-agency', 'switches-switch-shipping-agency'];

    private const POSITIONS = ['region', 'sub_region', 'country', 'sub_country'];

    public function up(): void
    {
        if (! Schema::hasTable('admin_permissions')) {
            return;
        }
        $ids = DB::table('admin_permissions')->whereIn('slug', self::SLUGS)->pluck('slug', 'id');
        if ($ids->isEmpty()) {
            return;
        }

        $this->ensureBackup();
        DB::transaction(function () use ($ids) {
            $this->removeFromRoles($ids->all());
            $this->removeFromAccounts($ids->all());
        });

        DB::afterCommit(function () {
            Cache::add('admin_perm_cache_version', 1);
            Cache::increment('admin_perm_cache_version');
            Cache::forget('rbac_super_role_ids');
        });
    }

    public function down(): void
    {
    }

    private function ensureBackup(): void
    {
        if (Schema::hasTable(self::BACKUP)) {
            return;
        }
        Schema::create(self::BACKUP, function (Blueprint $table) {
            $table->id();
            $table->string('holder', 12);           // role | account
            $table->unsignedBigInteger('holder_id');
            $table->unsignedBigInteger('permission_id');
            $table->string('permission_slug', 191);
            $table->timestamp('removed_at')->nullable();
        });
    }

    /** @param array<int,string> $ids permission id => slug */
    private function removeFromRoles(array $ids): void
    {
        if (! Schema::hasTable('admin_role_permissions') || ! Schema::hasTable('admin_roles')) {
            return;
        }

        $roles = DB::table('admin_roles')->where(function ($q) {
            $q->whereIn('slug', self::POSITIONS);
            if (Schema::hasColumn('admin_roles', 'type')) {
                $q->orWhereIn('type', self::POSITIONS);
            }
        })->pluck('id');
        if ($roles->isEmpty()) {
            return;
        }

        $links = DB::table('admin_role_permissions')->whereIn('role_id', $roles)->whereIn('permission_id', array_keys($ids))->get(['role_id', 'permission_id']);
        foreach ($links as $link) {
            DB::table(self::BACKUP)->insert(['holder' => 'role', 'holder_id' => $link->role_id, 'permission_id' => $link->permission_id, 'permission_slug' => $ids[$link->permission_id], 'removed_at' => now()]);
        }
        DB::table('admin_role_permissions')->whereIn('role_id', $roles)->whereIn('permission_id', array_keys($ids))->delete();
    }

    /** @param array<int,string> $ids permission id => slug */
    private function removeFromAccounts(array $ids): void
    {
        if (! Schema::hasTable('admin_user_permissions') || ! Schema::hasTable('admin_users') || ! Schema::hasColumn('admin_users', 'type')) {
            return;
        }

        $users = DB::table('admin_users')->whereIn('type', self::POSITIONS)->pluck('id');
        if ($users->isEmpty()) {
            return;
        }

        $links = DB::table('admin_user_permissions')->whereIn('user_id', $users)->whereIn('permission_id', array_keys($ids))->get(['user_id', 'permission_id']);
        foreach ($links as $link) {
            DB::table(self::BACKUP)->insert(['holder' => 'account', 'holder_id' => $link->user_id, 'permission_id' => $link->permission_id, 'permission_slug' => $ids[$link->permission_id], 'removed_at' => now()]);
        }
        DB::table('admin_user_permissions')->whereIn('user_id', $users)->whereIn('permission_id', array_keys($ids))->delete();
    }
};

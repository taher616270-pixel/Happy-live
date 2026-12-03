<?php

declare(strict_types=1);

namespace Modules\Chat\Tests\Feature;

use App\Features\OctaneReloader;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * An older server holds the chat permissions under their old English names ("Browse chat stats"). feature:upgrade --apply brings the
 * names to the translated ones, so the role screen reads in Arabic there too.
 */
#[\PHPUnit\Framework\Attributes\Group('needs-features')]
final class ChatPermissionNamesUpgradeTest extends TestCase
{
    use DatabaseTransactions;

    public function test_an_old_named_chat_permission_row_reads_in_arabic_after_feature_upgrade_apply(): void
    {
        $this->markTestSkipped('waits for the base: PanelSlotsApplier must refresh the name of a row it already planted on upgrade (ammar-perm-names-upgrade-1116)');

        $file = sys_get_temp_dir() . '/chat-perm-names-' . bin2hex(random_bytes(5)) . '.json';
        file_put_contents($file, json_encode(['Chat' => true]));
        config(['modules.activators.file.statuses-file' => $file]);
        DB::table('app_features')->where('slug', 'chat')->delete();
        DB::table('app_features')->insert(['name' => 'chat', 'slug' => 'chat', 'status' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $this->app->instance(OctaneReloader::class, new class() extends OctaneReloader {
            protected function running(): bool
            {
                return false;
            }
        });

        try {
            Artisan::call('feature:upgrade', ['feature' => 'chat', '--apply' => true]);
            $id = (int) DB::table('admin_permissions')->where('slug', 'chat.browse-statistics')->value('id');
            $this->assertGreaterThan(0, $id, Artisan::output());

            // the state of a server installed before the names were keys
            DB::table('admin_permissions')->where('id', $id)->update(['name' => 'Browse chat stats', 'name_ar' => null]);

            $exit = Artisan::call('feature:upgrade', ['feature' => 'chat', '--apply' => true]);

            $this->assertSame(0, $exit, Artisan::output());
            $row = DB::table('admin_permissions')->where('id', $id)->first(['name', 'name_ar']);
            $this->assertSame('Browse chat statistics', $row->name);
            $this->assertSame('عرض إحصائيات الدردشة', $row->name_ar);
        } finally {
            @unlink($file);
            @unlink($file . '.lock');
            @unlink(substr($file, 0, -5) . '_versions.json');
        }
    }
}

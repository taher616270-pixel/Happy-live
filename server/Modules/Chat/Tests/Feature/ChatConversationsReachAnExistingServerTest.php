<?php

declare(strict_types=1);

namespace Modules\Chat\Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class ChatConversationsReachAnExistingServerTest extends TestCase
{
    use DatabaseTransactions;

    private const PERMISSION = 'chat.browse-conversations';

    private const STATS_PERMISSION = 'chat.browse-statistics';

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir() . '/chat-upgrade-' . bin2hex(random_bytes(4));
        mkdir($this->dir, 0777, true);
        file_put_contents($this->dir . '/modules_statuses.json', json_encode(['Chat' => true]));
        config(['modules.activators.file.statuses-file' => $this->dir . '/modules_statuses.json']);
        if (! DB::table('app_features')->where('slug', 'chat')->exists()) {
            DB::table('app_features')->insert(['slug' => 'chat', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        }
        $this->takeTheNewRowsAway();
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir . '/*') ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($this->dir);
        parent::tearDown();
    }

    private function takeTheNewRowsAway(): void
    {
        foreach ([self::PERMISSION, self::STATS_PERMISSION] as $slug) {
            $permissionId = DB::table('admin_permissions')->where('slug', $slug)->value('id');
            if ($permissionId !== null) {
                DB::table('admin_role_permissions')->where('permission_id', $permissionId)->delete();
                DB::table('admin_permissions')->where('id', $permissionId)->delete();
            }
        }
        DB::table('admin_menu')->whereIn('uri', ['chat-conversations', 'chat-activity'])->delete();
        DB::table('feature_panel_rows')->where('feature_slug', 'chat')->where(
            fn ($q) => $q->whereIn('ref_key', [self::PERMISSION, self::STATS_PERMISSION, 'chat-conversations', 'chat-activity'])
        )->delete();
    }

    private function planted(): array
    {
        return [
            'permission' => DB::table('admin_permissions')->whereIn('slug', [self::PERMISSION, self::STATS_PERMISSION])->count() === 2,
            'menu' => DB::table('admin_menu')->whereIn('uri', ['chat-conversations', 'chat-activity'])->count(),
        ];
    }

    public function test_the_dry_run_names_the_rows_and_writes_none(): void
    {
        $this->assertSame(['permission' => false, 'menu' => 0], $this->planted());

        Artisan::call('feature:upgrade', ['feature' => 'chat']);

        $this->assertStringContainsString(self::PERMISSION, Artisan::output());
        $this->assertSame(['permission' => false, 'menu' => 0], $this->planted());
    }

    public function test_upgrade_plants_the_permission_and_the_menu_row_under_chat_once(): void
    {
        $this->assertSame(0, Artisan::call('feature:upgrade', ['feature' => 'chat', '--apply' => true]), Artisan::output());

        $this->assertSame(['permission' => true, 'menu' => 2], $this->planted());
        $section = DB::table('admin_menu')->where('parent_id', 0)->where('title', 'Chat')->whereNull('uri')->value('id');
        $this->assertNotNull($section, 'the Chat section exists');
        $this->assertSame((int) $section, (int) DB::table('admin_menu')->where('uri', 'chat-conversations')->value('parent_id'), 'the row sits inside the Chat section');

        Artisan::call('feature:upgrade', ['feature' => 'chat', '--apply' => true]);
        $this->assertSame(['permission' => true, 'menu' => 2], $this->planted(), 'a second run changes nothing');
    }
}

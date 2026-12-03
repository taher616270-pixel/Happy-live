<?php

namespace Modules\Emoji\Tests\Feature\Regression;

use App\Models\Admin;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;

/**
 * Regression (voice-room/meow-live-backend#228 independent review): after
 * d84c3cbd moved EmojiCategory to Modules\Emoji\Entities\EmojiCategory, the
 * vendor grid-sortable package posts `_model` = get_class of the REAL model
 * class of whichever grid called ->sortable(). For the emoji-categories grid
 * that is now Modules\Emoji\Entities\EmojiCategory.
 *
 * app/Admin/Controllers/OctaneGridSortableController::SORTABLE_MODEL_PERMISSIONS
 * kept keying off the pre-move \App\Models\EmojiCategory::class, which no
 * longer exists. array_key_exists() on the new FQCN failed, so every
 * drag-and-drop reorder on admin/emoji-categories 403'd for every admin,
 * including one holding edit-emoji-categories. Fails on the pre-fix code
 * (403 instead of 200); fixed by pointing that map entry at the new FQCN.
 */
class EmojiCategorySortableRegressionTest extends \Tests\TestCase
{
    use \Illuminate\Foundation\Testing\DatabaseTransactions;
    use ProvisionsAdminRbac;

    public function test_an_editor_with_edit_emoji_categories_can_still_reorder_them(): void
    {
        $catAId = DB::table('emoji_categories')->insertGetId([
            'title' => json_encode(['en' => 'ProbeCatA']),
            'type' => 'probe', 'sort' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $catBId = DB::table('emoji_categories')->insertGetId([
            'title' => json_encode(['en' => 'ProbeCatB']),
            'type' => 'probe', 'sort' => 2, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $editorId = $this->makeEmployee('probe-emoji-cat-editor', ['edit-emoji-categories']);

        $response = $this->actingAs(Admin::find($editorId), 'admin')
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->post('/admin/_grid-sortable_', [
                '_model' => \Modules\Emoji\Entities\EmojiCategory::class,
                '_sort'  => [
                    ['key' => $catBId],
                    ['key' => $catAId],
                ],
            ]);

        $this->assertSame(
            200,
            $response->getStatusCode(),
            'Expected the sortable reorder to succeed for an editor holding edit-emoji-categories, got: ' . $response->getStatusCode() . ' body=' . $response->getContent()
        );
    }

    private function makeEmployee(string $tag, array $permissionSlugs): int
    {
        $suffix = uniqid();

        $adminId = DB::table('admin_users')->insertGetId([
            'email'   => $tag . '-' . $suffix,
            'password'   => bcrypt('x'),
            'name'       => 'Probe-' . $tag,
            'type'       => 'employee',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $roleId = $this->adminRoleId($tag . '-' . $suffix, ['name' => 'Probe ' . $tag]);

        DB::table('admin_role_users')->insert([
            'role_id'    => $roleId,
            'user_id'    => $adminId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach ($permissionSlugs as $slug) {
            $permissionId = DB::table('admin_permissions')->where('slug', $slug)->value('id');
            if (!$permissionId) {
                $permissionId = DB::table('admin_permissions')->insertGetId([
                    'name'        => $slug,
                    'slug'        => $slug,
                    'http_method' => '',
                    'http_path'   => '',
                    'created_at'  => now(),
                    'updated_at'  => now(),
                ]);
            }
            DB::table('admin_role_permissions')->insert([
                'role_id'       => $roleId,
                'permission_id' => $permissionId,
                'created_at'    => now(),
                'updated_at'    => now(),
            ]);
        }

        return (int) $adminId;
    }
}

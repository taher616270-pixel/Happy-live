<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    private const SLUG = 'chat';

    private const PERMISSIONS = ['browse-chat-report'];

    private const LEAVES = ['chat-reports'];


    public function up(): void
    {
        foreach (DB::table('admin_permissions')->whereIn('slug', self::PERMISSIONS)->get(['id', 'slug']) as $p) {
            $this->record('permission', $p->slug, (int) $p->id);
        }

        $section = DB::table('admin_menu')->where('parent_id', 0)->where('title', 'Chat & Groups')->whereNull('uri')->first(['id']);
        if ($section !== null) {
            $this->record('menu', 'section:Chat & Groups', (int) $section->id);
        }
        foreach (DB::table('admin_menu')->whereIn('uri', self::LEAVES)->get(['id', 'uri']) as $leaf) {
            $this->record('menu', $leaf->uri, (int) $leaf->id);
        }
    }

    public function down(): void
    {
    }

    private function record(string $kind, string $key, int $id): void
    {
        DB::table('feature_panel_rows')->updateOrInsert(
            ['feature_slug' => self::SLUG, 'kind' => $kind, 'ref_key' => $key],
            ['ref_id' => $id, 'created_at' => now()],
        );
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    private const OLD = 'Chat & Groups';

    private const NEW = 'Chat';

    public function up(): void
    {
        $this->retitle(self::OLD, self::NEW);
    }

    public function down(): void
    {
        $this->retitle(self::NEW, self::OLD);
    }

    private function retitle(string $from, string $to): void
    {
        if (! Schema::hasTable('admin_menu')) {
            return;
        }

        $section = DB::table('admin_menu')->where('parent_id', 0)->where('title', $from)->whereNull('uri')->first(['id']);
        if ($section === null || DB::table('admin_menu')->where('parent_id', 0)->where('title', $to)->whereNull('uri')->exists()) {
            return;
        }

        DB::table('admin_menu')->where('id', $section->id)->update(['title' => $to]);

        if (! Schema::hasTable('feature_panel_rows')) {
            return;
        }
        foreach (DB::table('feature_panel_rows')->where('kind', 'menu')->where('ref_key', 'section:' . $from)->get(['feature_slug']) as $row) {
            $taken = DB::table('feature_panel_rows')->where('feature_slug', $row->feature_slug)->where('kind', 'menu')->where('ref_key', 'section:' . $to)->exists();
            $query = DB::table('feature_panel_rows')->where('feature_slug', $row->feature_slug)->where('kind', 'menu')->where('ref_key', 'section:' . $from);
            $taken ? $query->delete() : $query->update(['ref_key' => 'section:' . $to]);
        }
    }
};

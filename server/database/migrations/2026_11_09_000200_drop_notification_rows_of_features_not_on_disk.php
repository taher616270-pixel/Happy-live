<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A notification row belongs to the feature that planted it (notification_templates.feature_slug) and goes when the feature goes. A database kept
     * from a fuller install still holds the rows of features whose folder (Modules/<X>/feature.json) is not on this server: the notifications screen
     * then lists a switch for something nobody sends. Those rows go - with their translations and the users' choices of their types - after being
     * copied to bak_* tables, which down() restores. What counts is the feature.json on disk, not whether the module is switched on.
     */
    private const BACKUPS = [
        'bak_notification_templates' => 'notification_templates',
        'bak_notification_template_texts' => 'translation_values',
        'bak_notification_template_keys' => 'translation_keys',
        'bak_notification_prefs' => 'user_notification_prefs',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('notification_templates') || ! Schema::hasColumn('notification_templates', 'feature_slug')) {
            return;
        }

        $onDisk = $this->slugsOnDisk();
        $rows = DB::table('notification_templates')->whereNotNull('feature_slug')->where('feature_slug', '<>', '')->get(['id', 'feature_slug', 'type_key']);
        $orphans = $rows->reject(fn ($r) => in_array($r->feature_slug, $onDisk, true));
        if ($orphans->isEmpty()) {
            return;
        }

        $ids = $orphans->pluck('id')->all();
        $stillTyped = $rows->filter(fn ($r) => in_array($r->feature_slug, $onDisk, true))->pluck('type_key')->filter()->all();
        $types = array_values(array_diff($orphans->pluck('type_key')->filter()->unique()->all(), $stillTyped));

        $keyIds = Schema::hasTable('translation_keys') && Schema::hasTable('translation_values')
            ? DB::table('translation_keys')->where('ref_table', 'notification_templates')->whereIn('ref_id', $ids)->pluck('id')->all()
            : [];
        $prefs = $types !== [] && Schema::hasTable('user_notification_prefs');

        // the copies first (creating a table commits), then the deletes together
        $this->save('bak_notification_templates', 'notification_templates', fn ($q) => $q->whereIn('id', $ids));
        if ($keyIds !== []) {
            $this->save('bak_notification_template_keys', 'translation_keys', fn ($q) => $q->whereIn('id', $keyIds));
            $this->save('bak_notification_template_texts', 'translation_values', fn ($q) => $q->whereIn('key_id', $keyIds));
        }
        if ($prefs) {
            $this->save('bak_notification_prefs', 'user_notification_prefs', fn ($q) => $q->whereIn('type_key', $types));
        }

        DB::transaction(function () use ($ids, $types, $keyIds, $prefs): void {
            if ($keyIds !== []) {
                DB::table('translation_values')->whereIn('key_id', $keyIds)->delete();
                DB::table('translation_keys')->whereIn('id', $keyIds)->delete();
            }
            if ($prefs) {
                DB::table('user_notification_prefs')->whereIn('type_key', $types)->delete();
            }
            DB::table('notification_templates')->whereIn('id', $ids)->delete();
        });
    }

    public function down(): void
    {
        foreach (array_reverse(self::BACKUPS, true) as $backup => $table) {
            if (! Schema::hasTable($backup) || ! Schema::hasTable($table)) {
                continue;
            }
            DB::statement("INSERT IGNORE INTO `{$table}` SELECT * FROM `{$backup}`");
        }
        foreach (array_keys(self::BACKUPS) as $backup) {
            Schema::dropIfExists($backup);
        }
    }

    /**
     * The slugs of the features on this server. It stops (nothing is deleted) when the answer cannot be trusted: there are module folders but no
     * readable feature.json at all, or one feature.json is not valid JSON - an empty list would make every feature's rows look left behind.
     *
     * @return list<string>
     */
    private function slugsOnDisk(): array
    {
        $slugs = [];
        foreach (glob(base_path('Modules/*/feature.json')) ?: [] as $file) {
            $raw = is_readable($file) ? file_get_contents($file) : false;
            $manifest = $raw === false ? null : json_decode($raw, true);
            if (! is_array($manifest)) {
                throw new RuntimeException("{$file} is unreadable or is not valid JSON: the notification rows are left as they are.");
            }
            if (is_string($manifest['slug'] ?? null) && $manifest['slug'] !== '') {
                $slugs[] = $manifest['slug'];
            }
        }
        if ($slugs === [] && (glob(base_path('Modules/*'), GLOB_ONLYDIR) ?: []) !== []) {
            throw new RuntimeException('Modules/ has folders but no readable feature.json: the notification rows are left as they are.');
        }

        return $slugs;
    }

    /** copy the rows that are about to go into the backup table (created like the original), once: a second run adds nothing */
    private function save(string $backup, string $table, callable $where): void
    {
        if (! Schema::hasTable($backup)) {
            DB::statement("CREATE TABLE `{$backup}` LIKE `{$table}`");
        }
        $ids = $where(DB::table($table))->pluck('id')->all();
        foreach (array_chunk($ids, 500) as $chunk) {
            DB::statement("INSERT IGNORE INTO `{$backup}` SELECT * FROM `{$table}` WHERE `id` IN (" . implode(',', array_fill(0, count($chunk), '?')) . ')', array_map('intval', $chunk));
        }
    }
};

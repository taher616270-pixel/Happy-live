<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('reals', 'user_id')
            && !$this->indexNameExists('reals', 'idx_reals_user_id')
            && !$this->leadingColumnsExist('reals', ['user_id'])) {
            DB::statement('ALTER TABLE reals ADD INDEX idx_reals_user_id (user_id), ALGORITHM=INPLACE, LOCK=NONE');
        }

        if (Schema::hasColumn('moment', 'user_id')
            && Schema::hasColumn('moment', 'created_at')
            && !$this->indexNameExists('moment', 'idx_moment_user_created')
            && !$this->leadingColumnsExist('moment', ['user_id', 'created_at'])) {
            DB::statement('ALTER TABLE moment ADD INDEX idx_moment_user_created (user_id, created_at), ALGORITHM=INPLACE, LOCK=NONE');
        }

        if (Schema::hasColumn('chat_messages', 'user_id')
            && Schema::hasColumn('chat_messages', 'status')
            && !$this->indexNameExists('chat_messages', 'idx_chat_user_status')
            && !$this->leadingColumnsExist('chat_messages', ['user_id', 'status'])) {
            DB::statement('ALTER TABLE chat_messages ADD INDEX idx_chat_user_status (user_id, status), ALGORITHM=INPLACE, LOCK=NONE');
        }

        if (Schema::hasColumn('follows', 'status')
            && !$this->indexNameExists('follows', 'idx_follows_followed_user_status')
            && !$this->leadingColumnsExist('follows', ['followed_user_id', 'user_id', 'status'])) {
            DB::statement('ALTER TABLE follows ADD INDEX idx_follows_followed_user_status (followed_user_id, user_id, status), ALGORITHM=INPLACE, LOCK=NONE');
        }
    }

    public function down(): void
    {
        if ($this->indexNameExists('reals', 'idx_reals_user_id')) {
            DB::statement('ALTER TABLE reals DROP INDEX idx_reals_user_id, ALGORITHM=INPLACE, LOCK=NONE');
        }

        if ($this->indexNameExists('moment', 'idx_moment_user_created')) {
            DB::statement('ALTER TABLE moment DROP INDEX idx_moment_user_created, ALGORITHM=INPLACE, LOCK=NONE');
        }

        if ($this->indexNameExists('chat_messages', 'idx_chat_user_status')) {
            DB::statement('ALTER TABLE chat_messages DROP INDEX idx_chat_user_status, ALGORITHM=INPLACE, LOCK=NONE');
        }

        if ($this->indexNameExists('follows', 'idx_follows_followed_user_status')) {
            DB::statement('ALTER TABLE follows DROP INDEX idx_follows_followed_user_status, ALGORITHM=INPLACE, LOCK=NONE');
        }
    }

    private function indexNameExists(string $table, string $index): bool
    {
        $databaseName = Schema::getConnection()->getDatabaseName();

        $result = DB::select(
            'SELECT COUNT(*) as count
             FROM information_schema.statistics
             WHERE table_schema = ?
               AND table_name = ?
               AND index_name = ?',
            [$databaseName, $table, $index]
        );

        return $result[0]->count > 0;
    }

    private function leadingColumnsExist(string $table, array $leadingColumns): bool
    {
        $databaseName = Schema::getConnection()->getDatabaseName();

        $rows = DB::select(
            'SELECT index_name, seq_in_index, column_name
             FROM information_schema.statistics
             WHERE table_schema = ?
               AND table_name = ?
             ORDER BY index_name, seq_in_index',
            [$databaseName, $table]
        );

        $byIndex = [];
        foreach ($rows as $row) {
            $r = array_change_key_case((array) $row, CASE_LOWER);
            $byIndex[$r['index_name']][] = $r['column_name'];
        }

        foreach ($byIndex as $columns) {
            if (array_slice($columns, 0, count($leadingColumns)) === $leadingColumns) {
                return true;
            }
        }

        return false;
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('f_chat__hide_chat_backup')) {
            Schema::create('f_chat__hide_chat_backup', function (Blueprint $table) {
                $table->id();
                $table->string('kind', 16);
                $table->unsignedBigInteger('user_id')->nullable();
                $table->string('value', 255)->nullable();
                $table->timestamp('created_at')->useCurrent();
            });
        }

        if (Schema::hasTable('user_settings') && Schema::hasColumn('user_settings', 'hide_chat')) {
            DB::table('user_settings')->where('hide_chat', '<>', 1)->whereNotNull('user_id')->chunkById(500, function ($rows) {
                DB::table('f_chat__hide_chat_backup')->insert($rows->map(fn ($row) => ['kind' => 'user', 'user_id' => $row->user_id, 'value' => (string) $row->hide_chat])->all());
            });

            Schema::table('user_settings', function (Blueprint $table) {
                $table->dropColumn('hide_chat');
            });
        }

        if (Schema::hasTable('settings')) {
            $setting = DB::table('settings')->where('key', 'chat_status')->first();
            if ($setting !== null) {
                DB::table('f_chat__hide_chat_backup')->insert(['kind' => 'setting', 'user_id' => null, 'value' => $setting->value]);
                DB::table('settings')->where('key', 'chat_status')->delete();
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('user_settings') && ! Schema::hasColumn('user_settings', 'hide_chat')) {
            Schema::table('user_settings', function (Blueprint $table) {
                $table->boolean('hide_chat')->default(true);
            });
        }

        if (! Schema::hasTable('f_chat__hide_chat_backup')) {
            return;
        }

        if (Schema::hasTable('user_settings') && Schema::hasColumn('user_settings', 'hide_chat')) {
            foreach (DB::table('f_chat__hide_chat_backup')->where('kind', 'user')->orderBy('id')->get() as $row) {
                DB::table('user_settings')->where('user_id', $row->user_id)->update(['hide_chat' => (int) $row->value]);
            }
        }

        $setting = DB::table('f_chat__hide_chat_backup')->where('kind', 'setting')->orderByDesc('id')->first();
        if ($setting !== null && Schema::hasTable('settings') && ! DB::table('settings')->where('key', 'chat_status')->exists()) {
            DB::table('settings')->insert(['key' => 'chat_status', 'value' => $setting->value, 'created_at' => now(), 'updated_at' => now()]);
        }

        Schema::dropIfExists('f_chat__hide_chat_backup');
    }
};

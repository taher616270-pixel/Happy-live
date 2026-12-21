<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Runtime repair for installations whose migration history says the baseline
 * ran but which are missing one or more runtime tables. Every create is guarded
 * and adds an empty table only; existing rows/tables are never dropped or
 * rewritten. The schema dump is only used for a genuinely empty database.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('settings')) {
            Schema::create('settings', function (Blueprint $table) {
                $table->engine = 'InnoDB';
                $table->charset = 'utf8mb4';
                $table->collation = 'utf8mb4_unicode_ci';
                $table->id();
                $table->string('key');
                $table->longText('value')->nullable();
                $table->timestamps();
                $table->string('type')->nullable();
                $table->string('input_type')->nullable();
                $table->unsignedBigInteger('item_id')->nullable();
                $table->index('key', 'settings_key_index');
            });
        }

        if (! Schema::hasTable('translation_app_deltas')) {
            Schema::create('translation_app_deltas', function (Blueprint $table) {
                $table->engine = 'InnoDB';
                $table->charset = 'utf8mb4';
                $table->collation = 'utf8mb4_unicode_ci';
                $table->string('language_code', 10);
                $table->unsignedBigInteger('version');
                $table->mediumText('changes');
                $table->timestamp('created_at')->nullable();
                $table->primary(['language_code', 'version']);
            });
        }

        if (! Schema::hasTable('translation_keys')) {
            Schema::create('translation_keys', function (Blueprint $table) {
                $table->engine = 'InnoDB';
                $table->charset = 'utf8mb4';
                $table->collation = 'utf8mb4_unicode_ci';
                $table->id();
                $table->unsignedTinyInteger('kind')->default(1);
                $table->unsignedTinyInteger('source')->default(1);
                $table->string('namespace', 64)->nullable();
                $table->string('group_name', 64)->nullable();
                $table->text('key_text');
                $table->char('key_hash', 40);
                $table->unsignedTinyInteger('scope_app')->default(0);
                $table->unsignedTinyInteger('scope_panel')->default(0);
                $table->unsignedTinyInteger('in_bundle')->default(0);
                $table->unsignedTinyInteger('unclassified')->default(0);
                $table->string('ref_table', 64)->nullable();
                $table->unsignedBigInteger('ref_id')->nullable();
                $table->string('ref_field', 64)->nullable();
                $table->text('source_text')->nullable();
                $table->char('source_hash', 40)->nullable();
                $table->string('feature_slug', 64)->nullable();
                $table->unsignedTinyInteger('status')->default(1);
                $table->unsignedTinyInteger('sensitive')->default(0);
                $table->unsignedTinyInteger('is_html')->default(0);
                $table->string('context', 255)->nullable();
                $table->timestamps();
                $table->unique(['kind', 'key_hash'], 'translation_keys_kind_hash_unique');
                $table->index(['ref_table', 'ref_id', 'ref_field'], 'translation_keys_ref_index');
                $table->index(['status', 'scope_app'], 'translation_keys_status_app_index');
                $table->index(['status', 'scope_panel'], 'translation_keys_status_panel_index');
                $table->index('feature_slug', 'translation_keys_feature_index');
            });
        }

        if (! Schema::hasTable('translation_values')) {
            Schema::create('translation_values', function (Blueprint $table) {
                $table->engine = 'InnoDB';
                $table->charset = 'utf8mb4';
                $table->collation = 'utf8mb4_unicode_ci';
                $table->id();
                $table->unsignedBigInteger('key_id');
                $table->string('language_code', 10);
                $table->mediumText('text');
                $table->unsignedTinyInteger('origin')->default(2);
                $table->unsignedTinyInteger('reviewed')->default(0);
                $table->unsignedTinyInteger('quarantined')->default(0);
                $table->char('source_hash', 40)->nullable();
                $table->unsignedBigInteger('run_id')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
                $table->unique(['key_id', 'language_code'], 'translation_values_key_language_unique');
                $table->index('run_id', 'translation_values_run_index');
                $table->index(['language_code', 'reviewed'], 'translation_values_language_reviewed_index');
                $table->foreign('key_id', 'translation_values_key_foreign')->references('id')->on('translation_keys')->onDelete('cascade');
            });
        }

        if (! Schema::hasTable('translation_versions')) {
            Schema::create('translation_versions', function (Blueprint $table) {
                $table->engine = 'InnoDB';
                $table->charset = 'utf8mb4';
                $table->collation = 'utf8mb4_unicode_ci';
                $table->string('language_code', 10);
                $table->unsignedTinyInteger('scope');
                $table->unsignedBigInteger('version')->default(0);
                $table->timestamp('updated_at')->nullable();
                $table->primary(['language_code', 'scope']);
            });
        }

        if (! Schema::hasTable('translation_stats')) {
            Schema::create('translation_stats', function (Blueprint $table) {
                $table->engine = 'InnoDB';
                $table->charset = 'utf8mb4';
                $table->collation = 'utf8mb4_unicode_ci';
                $table->string('language_code', 10);
                $table->unsignedTinyInteger('scope');
                $table->unsignedInteger('total')->default(0);
                $table->unsignedInteger('translated')->default(0);
                $table->unsignedInteger('stale')->default(0);
                $table->timestamp('updated_at')->nullable();
                $table->primary(['language_code', 'scope']);
            });
        }
    }

    public function down(): void
    {
        // Runtime repair only; never drop tables or data.
    }
};

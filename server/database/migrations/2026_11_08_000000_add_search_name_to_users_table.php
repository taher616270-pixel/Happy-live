<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * users.search_name: the name in one normalised spelling, so a search finds "احمد" for "أَحْمَد". Kept by the User model on every save;
 * the rows that exist are filled in steps by id (safe to run again: only the rows still without one).
 *
 * The spelling rules are written out here on purpose: a migration runs with nothing but the database (deploy ships migrations first), so
 * it must not call the application's text helper. They are the rules the helper had on the day this column was added.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'search_name')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('search_name', 200)->nullable()->index();
            });
        }

        $this->backfill();
    }

    private function backfill(int $step = 1000): void
    {
        $lastId = 0;
        do {
            $rows = DB::table('users')->where('id', '>', $lastId)->whereNull('search_name')
                ->orderBy('id')->limit($step)->get(['id', 'name']);
            foreach ($rows as $row) {
                DB::table('users')->where('id', $row->id)->whereNull('search_name')
                    ->update(['search_name' => mb_substr($this->normalize($row->name), 0, 200)]);
                $lastId = (int) $row->id;
            }
        } while ($rows->count() === $step);
    }

    private function normalize(mixed $text): string
    {
        if (! is_scalar($text)) {
            return '';
        }
        $text = (string) preg_replace('/[\x{0610}-\x{061A}\x{064B}-\x{065F}\x{0670}\x{06D6}-\x{06ED}\x{0640}]/u', '', (string) $text);
        $text = strtr($text, [
            'أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ٱ' => 'ا',
            'ؤ' => 'و',
            'ئ' => 'ي', 'ى' => 'ي', 'ی' => 'ي',
            'ة' => 'ه',
            'ک' => 'ك',
        ]);

        return trim((string) preg_replace('/\s+/u', ' ', mb_strtolower($text)));
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'search_name')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('search_name');
            });
        }
    }
};

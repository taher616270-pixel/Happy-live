<?php

declare(strict_types=1);

namespace Modules\WordFilter\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\WordFilter\Entities\SensitiveWord;

/**
 * The starter lists (Database/Seeders/data/<code>.php, one per language) into `sensitive_words`, one row per (language, word). Only into
 * an EMPTY table: once the table holds a word the seeder does nothing, so a word the admin deleted does not come back on a deploy and a
 * list the panel edited survives. A language with no file gets nothing - and never another language's list.
 */
class SensitiveWordsSeeder extends Seeder
{
    public function run(): void
    {
        if (SensitiveWord::query()->exists()) {
            return;
        }

        $added = 0;
        foreach (glob(__DIR__ . '/data/*.php') ?: [] as $file) {
            $added += SensitiveWord::addTerms(basename($file, '.php'), (array) require $file);
        }

        $this->command?->info('Word filter: ' . $added . ' words inserted.');
    }
}

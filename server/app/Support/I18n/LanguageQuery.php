<?php

namespace App\Support\I18n;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * I18N-1: `Language::query()->...->delete()` used to run one DELETE/UPDATE that never reached the model, so it skipped the
 * guard that keeps a default language alive. Here a bulk delete deletes the matching models one by one, so every one of them
 * goes through Language::delete().
 */
class LanguageQuery extends Builder
{
    /** All or none: one refusal (the default, the last enabled language) undoes the deletions before it. */
    public function delete()
    {
        return DB::transaction(function () {
            $deleted = 0;
            foreach ($this->get() as $language) {
                $deleted += $language->delete() ? 1 : 0;
            }

            return $deleted;
        });
    }

    /** Every one of them is refused unless it is the purge calling (see Language::delete()), so there is nothing to half-do. */
    public function forceDelete()
    {
        $deleted = 0;
        foreach ($this->get() as $language) {
            $deleted += $language->forceDelete() ? 1 : 0;
        }

        return $deleted;
    }
}

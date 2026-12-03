<?php

namespace App\Console\Commands;

use App\Models\I18n\TranslationValue;
use App\Models\Language;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * I18N-1: the only way a deleted language's translations are really removed. Dry-run unless --apply, and --apply must repeat
 * the exact number of values it is about to destroy, so a stale look at the count cannot approve a bigger deletion.
 */
class I18nPurgeLanguageCommand extends Command
{
    protected $signature = 'i18n:purge-language {code} {--apply} {--confirm-values= : the exact number of translations to destroy} {--early : allow before the retention window ends}';

    protected $description = 'Permanently remove a deleted language and its translations (dry-run unless --apply)';

    public function handle(): int
    {
        $code = (string) $this->argument('code');

        if (preg_match(Language::CODE_PATTERN, $code) !== 1) {
            $this->error('Not a language code.');

            return self::FAILURE;
        }

        $language = Language::onlyTrashed()->where('code', $code)->first();
        if ($language === null) {
            $this->error("No deleted language '{$code}'. Only a deleted language can be purged; delete it first.");

            return self::FAILURE;
        }

        $values = TranslationValue::query()->where('language_code', $language->code)->count();
        $days = (int) $language->deleted_at->diffInDays(now(), true);

        $this->line("Language '{$language->code}' deleted {$days} day(s) ago (retention " . Language::RETENTION_DAYS . ' days).');
        $this->line("Translations that would be destroyed: {$values}.");

        if (! $this->option('apply')) {
            $this->info('Dry run: nothing changed. Add --apply --confirm-values=' . $values . ' to purge.');

            return self::SUCCESS;
        }

        if ($days < Language::RETENTION_DAYS && ! $this->option('early')) {
            $this->error('Still inside the retention window. Pass --early to purge now.');

            return self::FAILURE;
        }

        if ((string) $this->option('confirm-values') !== (string) $values) {
            $this->error("--confirm-values must be exactly {$values}; the count may have changed since you looked.");

            return self::FAILURE;
        }

        try {
            DB::transaction(function () use ($language, $values) {
                // the count approved above was read outside this transaction: read it again under the lock before destroying anything
                $now = TranslationValue::query()->where('language_code', $language->code)->lockForUpdate()->count();
                if ($now !== $values) {
                    throw new \DomainException("The number of translations changed from {$values} to {$now}; nothing was purged.");
                }
                $language->purge();
            });
        } catch (\DomainException) {
            $this->error('The number of translations changed since it was counted; nothing was purged. Run the command again.');

            return self::FAILURE;
        }

        $this->info("Purged '{$code}' and {$values} translation(s).");

        return self::SUCCESS;
    }
}

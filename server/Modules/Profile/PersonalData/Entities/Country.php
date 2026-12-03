<?php

namespace Modules\Profile\PersonalData\Entities;


use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use App\Support\LocalizedText;

class Country extends Model
{
    use \App\Models\Concerns\HasModelAttributeExtensions;

    protected $guarded = [];

    protected $casts = ['translations' => 'array'];

    public const ENABLED_CACHE_KEY = 'countries.enabled.v1';

    protected static function booted(): void
    {
        // forgotten twice: at once (a request after this line already reads the new row inside the same transaction) and again once the transaction is committed
        // (a request that rebuilt the list from the old rows between the two would otherwise keep it for the 5 minutes)
        $forget = function (): void {
            \Illuminate\Support\Facades\Cache::forget(self::ENABLED_CACHE_KEY);
            \Illuminate\Support\Facades\DB::afterCommit(fn () => \Illuminate\Support\Facades\Cache::forget(self::ENABLED_CACHE_KEY));
        };
        static::saved($forget);
        static::deleted($forget);
    }

    /** The languages a country name is stored in: every language the server ships (resources/lang). */
    public const NAME_LOCALES = ['ar', 'en', 'es', 'fa', 'he', 'hi', 'id', 'ja', 'ko', 'ms', 'nl', 'pl', 'pt', 'pt-BR', 'ru', 'tr', 'uk', 'ur', 'zh-CN', 'zh-TW'];

    public function users()
    {
        return $this->hasMany(User::class);
    }

    /**
     * Every country as [id => name in the reader's language], for a form's select. Disabled ones are in too: a user
     * already living in one must still read it.
     *
     * @return array<int, string>
     */
    public static function options(): array
    {
        $catalog = app(\Modules\Profile\PersonalData\Contracts\CountryCatalog::class);

        return static::query()->get()->mapWithKeys(fn ($c) => [$c->id => $catalog->nameOf($c)])->sort()->all();
    }

    public function transName()
    {
        return app(\Modules\Profile\PersonalData\Contracts\CountryCatalog::class)->nameOf($this);
    }

    /**
     * The country as an API payload: the same keys the raw model serialised
     * to, with `name` and `continent_name` in the reader's language.
     *
     * The bare model's `name` is the Arabic column, so `name` here follows the reader's language; `e_name` answers with the same text for the app
     * screens that still read it (the stored column is only the old English copy).
     * Deliberately not toArray(): the panel's edit forms fill from toArray(),
     * and a localised `name` there would overwrite the stored Arabic on save.
     */
    public function toApiArray(): array
    {
        $name = app(\Modules\Profile\PersonalData\Contracts\CountryCatalog::class)->nameOf($this);

        return array_merge($this->toArray(), [
            'name'           => $name,
            'e_name'         => $name,
            'continent_name' => LocalizedText::of($this, 'continent_name'),
        ]);
    }

    /** {@see toApiArray()} for whatever a relation returned; anything else untouched. */
    public static function forApi($country)
    {
        return $country instanceof self ? $country->toApiArray() : $country;
    }

    /**
     * What the Countries form typed in its ONE name box: the name in the panel's default language. Set by the form, read (and cleared)
     * by the saving hook below, which puts it into `translations` under that language.
     */
    public ?string $defaultNameInput = null;

    /** the name in the panel's default language: what the one name box of the form shows */
    public function defaultName(): string
    {
        $map = is_array($this->translations) ? $this->translations : [];
        $code = \App\Models\Language::defaultCode();
        $legacy = $code === 'ar' ? (string) $this->name : ($code === 'en' ? (string) $this->e_name : '');

        return trim((string) ($map[$code] ?? '')) !== '' ? (string) $map[$code] : ($legacy !== '' ? $legacy : (string) ($map['en'] ?? $this->name));
    }

    /**
     * `e_name` is kept for the readers that still select it (other features' lists and the app's country model): it answers with the
     * name in the reader's language, the same text `name` has in the API. The stored column is only the old English copy.
     */
    public function getENameAttribute($value)
    {
        if (! array_key_exists('translations', $this->attributes) || ! array_key_exists('e_name', $this->attributes)) {
            return $value;
        }
        $map = is_array($this->translations) ? $this->translations : [];
        foreach (array_unique([app()->getLocale(), \App\Models\Language::defaultCode(), 'en']) as $code) {
            if (isset($map[$code]) && is_string($map[$code]) && trim($map[$code]) !== '') {
                return $map[$code];
            }
        }

        return $value;
    }

    protected static function boot()
    {
        parent::boot();

        // ONE name is typed (the default language's): it is that language's entry of `translations`, which every reader prefers. The old
        // `name` (Arabic) and `e_name` (English) columns follow the entries of their languages, so the readers that still select them keep
        // answering; and a write that still goes to a column (a seeder, an old caller) is an edit of the entry of its language.
        static::saving(function (self $country) {
            $names = (array) $country->translations;
            $typed = $country->defaultNameInput;
            $country->defaultNameInput = null;
            if ($typed !== null && trim($typed) !== '') {
                $names[\App\Models\Language::defaultCode()] = trim($typed);
            } else {
                foreach (['name' => 'ar', 'e_name' => 'en'] as $column => $locale) {
                    $raw = $country->getAttributes()[$column] ?? null;
                    if ($country->isDirty($column) && trim((string) $raw) !== '') {
                        $names[$locale] = (string) $raw;
                    }
                }
            }
            if ($names !== (array) $country->translations) {
                $country->translations = $names;
            }
            foreach (['name' => 'ar', 'e_name' => 'en'] as $column => $locale) {
                $entry = $names[$locale] ?? null;
                if (is_string($entry) && trim($entry) !== '' && ($country->getAttributes()[$column] ?? null) !== $entry) {
                    $country->setAttribute($column, $entry);
                }
            }
            // name and e_name are both NOT NULL: a country typed in one language fills both
            $only = (string) ($names[\App\Models\Language::defaultCode()] ?? '');
            foreach (['name', 'e_name'] as $column) {
                if (trim((string) ($country->getAttributes()[$column] ?? '')) === '' && $only !== '') {
                    $country->setAttribute($column, $only);
                }
            }
        });

        static::saved(fn () => static::flushListCaches());
        static::deleted(fn () => static::flushListCaches());
    }

    /**
     * Every cached country list in the product; countries is the single
     * source of truth, so create/update(status)/delete must be visible
     * everywhere immediately. Region-scoped header caches
     * (header_am_countries_{id}) are 5-min TTL and expire on their own.
     */
    public static function flushListCaches(): void
    {
        foreach ([
            'filter_countries_list',
            'countries_with_supporters',
            'header_all_countries',
        ] as $key) {
            \Cache::forget($key);
        }
    }

    protected function extensionArea(): string
    {
        return 'country';
    }
}

<?php

namespace Modules\Profile\PersonalData\Services;

use Modules\Profile\PersonalData\Contracts\CountryCatalog;
use Modules\Profile\PersonalData\Entities\Country;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

class EloquentCountryCatalog implements CountryCatalog
{
    public function enabled(): Collection
    {
        // every panel page asks for this list (the header pickers, the profile's forms); a country saved or deleted forgets it (Country::booted)
        return Cache::remember(Country::ENABLED_CACHE_KEY, 300, fn () => Country::query()->where('status', 1)->orderBy('e_name')->get());
    }

    public function find(int $id): ?Country
    {
        return Country::query()->find($id);
    }

    public function findByIso(?string $iso): ?Country
    {
        $iso = strtoupper(trim((string) $iso));

        return preg_match('/^[A-Z]{2}$/', $iso) === 1
            ? Country::query()->where('iso', $iso)->where('status', 1)->first()
            : null;
    }

    public function findByPhone(?string $phone): ?Country
    {
        $digits = ltrim(preg_replace('/\D+/', '', (string) $phone), '0');
        if ($digits === '') {
            return null;
        }

        $best = null;
        $bestLen = 0;
        foreach (Country::query()->where('status', 1)->whereNotNull('phone_code')->where('phone_code', '!=', '')->get() as $country) {
            $dial = ltrim($country->phone_code, '+');
            if ($dial !== '' && ctype_digit($dial) && strlen($dial) > $bestLen && str_starts_with($digits, $dial)) {
                $best = $country;
                $bestLen = strlen($dial);
            }
        }

        return $best;
    }

    public function suggest(?string $phone, ?string $deviceRegion): ?Country
    {
        return $this->findByPhone($phone) ?? $this->findByIso($deviceRegion);
    }

    public function nameOf(Country $country, ?string $locale = null): string
    {
        $locale = $locale ?: app()->getLocale();
        $map = is_array($country->translations) ? $country->translations : [];

        foreach (array_unique([$locale, \App\Models\Language::defaultCode(), 'en']) as $code) {
            if (is_string($map[$code] ?? null) && trim($map[$code]) !== '') {
                return $map[$code];
            }
        }
        $english = (string) ($country->getAttributes()['e_name'] ?? '');

        return $english !== '' ? $english : (string) $country->name;
    }
}

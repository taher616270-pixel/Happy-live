<?php

declare(strict_types=1);

namespace Modules\Profile\PersonalData\Services;

use Modules\Profile\PersonalData\Entities\Country;

/**
 * The country a new account gets (the sign-in methods that create accounts ask for it):
 * the ISO the app sent; else the longest dial code the phone starts with (when a phone is given); else, for the methods that
 * have neither, the placeholder country (dial code 101) when asked; else none. A country is never required.
 */
final class NewAccountCountry
{
    private const PLACEHOLDER_PHONE_CODE = '101';

    /**
     * @param  array{iso?:?string,phone?:?string,placeholder?:bool,none?:mixed}  $fields  `placeholder`: fall back to the placeholder country; `none`: the value of country_id when no country is found (the key is left out when this is not given)
     * @return array{country_id?:mixed} the column to set on the new account, or nothing
     */
    public function fieldsFor(array $fields): array
    {
        // auto mode: only the IP names the country (never the app's iso, a phone or a placeholder); none found = none, the app asks the user
        if (CountryMode::isAuto()) {
            $iso = app(IpCountry::class)->iso();
            $id = $iso ? Country::where('iso', $iso)->where('status', 1)->value('id') : null;

            return $id ? ['country_id' => (int) $id] : [];
        }

        $country = null;
        $iso = $fields['iso'] ?? null;
        if ($iso) {
            $country = Country::where('iso', strtoupper((string) $iso))->first();
        }

        $id = $country?->id;
        if (! $id) {
            $id = $this->idFromPhone($fields['phone'] ?? null);
        }
        if (! $id && ! empty($fields['placeholder'])) {
            $id = Country::where('phone_code', self::PLACEHOLDER_PHONE_CODE)->first()?->id;
        }

        if ($id) {
            return ['country_id' => (int) $id];
        }

        return array_key_exists('none', $fields) ? ['country_id' => $fields['none']] : [];
    }

    private function idFromPhone(?string $phone): ?int
    {
        $digits = ltrim(preg_replace('/\D+/', '', (string) $phone), '0');
        if ($digits === '') {
            return null;
        }

        $dialMap = Country::whereNotNull('phone_code')
            ->where('phone_code', '!=', '')
            ->get(['id', 'phone_code'])
            ->map(fn ($c) => ['id' => $c->id, 'dial' => ltrim($c->phone_code, '+')])
            ->filter(fn ($c) => $c['dial'] !== '' && ctype_digit($c['dial']))
            ->sortByDesc(fn ($c) => strlen($c['dial']))
            ->values();

        foreach ($dialMap as $c) {
            if (str_starts_with($digits, $c['dial'])) {
                return (int) $c['id'];
            }
        }

        return null;
    }
}

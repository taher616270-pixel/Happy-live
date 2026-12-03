<?php

namespace Modules\Profile\PersonalData\Contracts;

use Modules\Profile\PersonalData\Entities\Country;
use Illuminate\Support\Collection;

/**
 * The one list of countries. Every feature that needs "which countries exist,
 * what is this one called, which one does this phone belong to" asks here
 * instead of reading the `countries` table on its own.
 */
interface CountryCatalog
{
    /** @return Collection<int, Country> enabled countries, by English name */
    public function enabled(): Collection;

    public function find(int $id): ?Country;

    public function findByIso(?string $iso): ?Country;

    /** Longest dial-code prefix match; null when the phone matches no country. */
    public function findByPhone(?string $phone): ?Country;

    /**
     * The country to pre-select for someone who has not chosen yet: the phone's
     * country when there is a phone, otherwise the device region (ISO-2).
     */
    public function suggest(?string $phone, ?string $deviceRegion): ?Country;

    /** The country's name in $locale (request language when null). */
    public function nameOf(Country $country, ?string $locale = null): string;
}

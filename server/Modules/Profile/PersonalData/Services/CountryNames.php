<?php

declare(strict_types=1);

namespace Modules\Profile\PersonalData\Services;

use Modules\Profile\PersonalData\Contracts\CountryCatalog;
use Modules\Profile\PersonalData\Entities\Country;

/** The answer of the `countries.names` feature call: the name (reader's language) and the flag of the countries with these ids. */
class CountryNames
{
    public function __construct(private CountryCatalog $catalog) {}

    /**
     * An unknown id is absent from the answer; an empty $ids is an empty answer (never "all").
     *
     * @param  list<int|string>  $ids
     * @return array<int, array{name: string, flag: string}>
     */
    public function of(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if ($ids === []) {
            return [];
        }

        return Country::query()->whereIn('id', $ids)->get()
            ->mapWithKeys(fn (Country $c) => [(int) $c->id => ['name' => $this->catalog->nameOf($c), 'flag' => (string) ($c->flag ?: '')]])
            ->all();
    }
}

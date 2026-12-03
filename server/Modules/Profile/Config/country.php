<?php

return [
    // the country of an IP (auto mode): the CDN header (believed only when trust_country_header is true and the caller is inside cdn_ranges, PROFILE_COUNTRY_CDN_RANGES), then an optional MaxMind country file; neither = no country
    'country_header' => env('COUNTRY_IP_HEADER', 'CF-IPCountry'),
    'trust_country_header' => filter_var(env('PROFILE_COUNTRY_TRUST_HEADER', false), FILTER_VALIDATE_BOOLEAN),
    'cdn_ranges' => array_values(array_filter(array_map('trim', explode(',', (string) env('PROFILE_COUNTRY_CDN_RANGES', ''))))),
    'geoip_database' => env('GEOIP_DATABASE', ''),
];

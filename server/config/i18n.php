<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Tables whose language columns i18n:fold-columns may fold
    |--------------------------------------------------------------------------
    |
    | table => the columns of it that hold admin-written text (the duplicated "name_ar", "name_en" ...). A table that is not here, or
    | a column that is not listed for it, is refused: the command rewrites nothing but it READS the rows, and it must never be
    | pointed at a table of passwords or user data. A feature adds its table here when it converts it; the feature
    | manifest's `slots.translatable` replaces this list.
    |
    */
    'content_tables' => [
    ],
];

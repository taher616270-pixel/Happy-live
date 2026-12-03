<?php

return [
    'name' => 'Events',

    // SEED_TEST_DATA=true in the .env of a TEST server (never of a customer's): the one switch that lets the three test-data seeders run
    // (charge-king:seed-levels, weekly-star:seed-prizes, weekly-cp:seed-prizes). APP_ENV does not decide it: the test server runs APP_ENV=production.
    'seed_test_data' => env('SEED_TEST_DATA', false) === true,
];

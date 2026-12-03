<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Hourly wear:reconcile --only-expired --apply (#607)
    |--------------------------------------------------------------------------
    |
    | CLOSED by default. The sweep writes users.dress_N (it clears the column of anyone whose worn pack ended) and a client's
    | first run changes real rows, so it is switched on per client only after the owner has reviewed the dry-run CSV
    | (`php artisan wear:reconcile --csv=...`, which writes nothing). Then: WEAR_RECONCILE_SCHEDULE=true in that client's .env.
    |
    */

    'reconcile_schedule_enabled' => (bool) env('WEAR_RECONCILE_SCHEDULE', false),

];

<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Enforce the Idempotency-Key header
    |--------------------------------------------------------------------------
    |
    | Per-deployment (white-label) switch. The app builds in the field are NOT
    | guaranteed current. Defaulting this to true
    | would make EnsureIdempotentRequest reject every purchase from every
    | already-published app build the moment the layer is wired to a route,
    | because none of them send the header yet.
    |
    | false (default): a request with no key is let through unguarded — same
    | as today, no protection, but never blocked. A missing key is still
    | logged/counted (see EnsureIdempotentRequest) so each deployment can be
    | measured before its flag is flipped.
    |
    | true: a request with no key is rejected (428). Flip per deployment only
    | after measuring that its published app build is actually sending the
    | header on the endpoints wired to this guard.
    |
    */

    'enforce_key' => env('IDEMPOTENCY_ENFORCE_KEY', false),

    /*
    |--------------------------------------------------------------------------
    | Header-less duplicate window (seconds)
    |--------------------------------------------------------------------------
    |
    | Only for routes registered as `idempotent:<endpoint>,headerless`. A
    | request WITHOUT the header that is identical to one the same user sent
    | to the same endpoint within this many seconds is refused with 409
    | instead of charged again. Double submits seen in practice were
    | 3-4 seconds apart. 0 disables the header-less guard everywhere.
    |
    */

    'headerless_window_seconds' => (int) env('IDEMPOTENCY_HEADERLESS_WINDOW_SECONDS', 10),

];

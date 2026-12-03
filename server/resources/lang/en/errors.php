<?php

/*
 * One text per error code of the base (App\Errors\ErrorCatalog::BASE). A feature's own codes live in the feature's lang namespace.
 * Placeholders (:name) are filled from AppError::of($code, $vars).
 */
return [
    'common' => [
        'validation'      => 'Some of the data you sent is not valid.',
        'not_found'       => 'This was not found.',
        'forbidden'       => 'You are not allowed to do this.',
        'unauthenticated' => 'Unauthenticated',
        'throttled'       => 'Too many requests. Please try again in a moment.',
        'bad_request'     => 'This request is not valid.',
        'method_not_allowed' => 'This request method is not supported here.',
        'page_expired'    => 'Your session has expired. Please try again.',
        'refused'         => 'This could not be done.',
        'unavailable'     => 'This service is temporarily unavailable. Please try again later.',
        'server_error'    => 'Ops, something went wrong, please try again later',
    ],
    'auth' => [
        'invalid_code'         => 'This code is not valid or has expired.',
        'invalid_login_method' => 'This login method is not available.',
        'login_method_already_linked' => 'Your account already has a login method of this kind linked, so nothing was changed.',
        'email_not_configured' => 'Email login is not set up.',
        'email_send_failed'    => 'We could not send the code to your email right now. Please try again in a minute.',
    ],
];

<?php

return [
    'login.form_title'             => 'Login',
    'login.form_subtitle'          => 'Enter your details to continue',
    'login.forgot'                 => 'Forgot password?',
    'login.reset'                  => 'Reset your password',
    'login.or'                     => 'OR',
    'login.loading'                => 'Signing in...',
    'login.features.secure'        => 'Secure, encrypted login',
    'login.features.fast'          => 'Fast access to all features',
    'login.features.global'        => 'Manage everything from anywhere',

    'login.remember'        => 'Remember me',
    'login.rights'          => ' © 2023. All rights reserved',
    // Never nested under 'login' (unlike login.remember/login.rights above) -
    // resources/views/admin/notifications/admin.blade.php reads this exact
    // literal key.
    'login.loading.prepare' => 'Preparing notifications…',
    // The page's subtitle per panel. Its heading and badge are one key: login_portal.<portal>.
    'login_admin' => [
        'subtitle' => 'Log in to access the panel',
    ],
    // The panel's own name on its login page, one per portal.
    'login_portal' => [
        'admin' => 'Panel',
    ],

    'menu_titles'            => [],
    'removeAccount' => 'Delete user account',
    'returnAccount' => 'Restore user account',
    'chickDelete' => 'Are you sure you want to delete this item?',
    'password_reset.forgot_title' => 'Forgot your password?',
    'password_reset.forgot_sub' => 'Enter the email of your account. If it has an account, a link to choose a new password is sent to it.',
    'password_reset.send' => 'Send the link',
    'password_reset.sent' => 'If this email has an account, a link to choose a new password was sent to it. The link works once, for a short time.',
    'password_reset.back' => 'Back to Login',
    'password_reset.invalid_link' => 'This link is not valid any more. Ask for a new one.',
    'password_reset.done' => 'Your password was changed. Login with the new password.',
    'password_reset.mail_subject' => ':app - choose a new password',
    'password_reset.mail_intro' => 'Someone asked to choose a new password for your account. Open the link to do it:',
    'password_reset.mail_button' => 'Choose a new password',
    'password_reset.mail_expiry' => 'The link works once and for :minutes minutes.',
    'password_reset.mail_ignore' => 'If you did not ask for this, ignore this email: nothing changes.',
];

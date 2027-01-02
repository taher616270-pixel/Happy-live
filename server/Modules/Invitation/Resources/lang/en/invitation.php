<?php

return [
    'referrer_commission_percentage'      => 'Inviter commission (%)',
    'referrer_commission_percentage_help' => 'Share of what the invited user spends that goes to the inviter, for the commission period below.',
    'commission_duration_days'            => 'Commission period (days)',
    'commission_duration_days_help'       => 'How long the inviter keeps earning commission from the invited user. Zero means no time limit.',
    'withdrawal_limit'                    => 'Withdrawal limit (coins)',
    'withdrawal_limit_help'               => 'The most a user can withdraw from invitation earnings.',
    'rules_text'                          => 'Invitation rules',
    'rules_text_help'                     => 'The rules text shown on the invitation screen in the app. Written once, in the default language; the other languages come from the translations page.',
    'rules_translate_link'                => 'Translate to the other languages',
    'saved_successfully'                  => 'Invitation settings saved.',

    // Replies of GET add-code-invitation. The app shows `message` as-is;
    // `data.reason` carries the same name as the key.
    'stopped'                             => 'Invitation codes are turned off right now. Please try again later.',
    'device_in_use'                       => 'This device has already used an invitation code.',
    'user_not_found'                      => 'No user owns this code. Check it and try again.',
    'self_code'                           => 'You cannot use your own invitation code.',
    'validation_failed'                   => 'An invitation code can only be entered during the first 48 hours after your account is created.',
    'already_registered'                  => 'You have already used an invitation code.',
    'success'                             => 'Invitation code accepted.',
    'stop_for_all'                        => 'Close invitation code for all:',
    'extract_success'                     => ':coins coins were added to your balance.',
    'extract_empty'                       => 'You have no invitation income to extract yet.',
    'extract_limit_exceeded'              => 'The next amount is above the :limit coins you can extract per request.',
    'extract_ceiling'                     => 'Your balance is too high to add this income. Nothing was taken from it; try again later.',
];

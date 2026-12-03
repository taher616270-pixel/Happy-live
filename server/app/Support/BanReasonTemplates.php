<?php

namespace App\Support;

/**
 * Ready reasons for the ban form. `label` is the chip's text and `text` the sentence
 * filled into the Arabic and English reason fields (the user sees it in the app
 * language they use); both are panel translation keys, so no wording lives in code.
 * Staff can still edit the text before confirming.
 */
class BanReasonTemplates
{
    /** @return array<string, array{label: string, text: string}> */
    public static function all(): array
    {
        return [
            'fraud' => ['label' => 'Fraud', 'text' => 'Fraud or attempted scam against users.'],
            'abuse' => ['label' => 'Abusive language', 'text' => 'Use of profane or abusive language.'],
            'spam' => ['label' => 'Spam or ads', 'text' => 'Posting ads or spam.'],
            'sexual' => ['label' => 'Sexual content', 'text' => 'Posting sexual content.'],
            'minor' => ['label' => 'Underage user', 'text' => 'The user is under the allowed age.'],
            'impersonation' => ['label' => 'Impersonation', 'text' => 'Impersonating someone else.'],
        ];
    }
}

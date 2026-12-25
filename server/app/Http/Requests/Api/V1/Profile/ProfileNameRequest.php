<?php

namespace App\Http\Requests\Api\V1\Profile;

use App\Support\ProfileUpdateParts;
use App\Traits\RequestTrait;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The app's edit-my-profile request. The base judges the gender, the name (text of at most 50 characters) and the push token; the fields of the installed
 * features are judged by what they registered in ProfileUpdateParts (profile.rules).
 */
class ProfileNameRequest extends FormRequest
{
    use RequestTrait;

    protected function prepareForValidation(): void
    {
        // The web first-info form shows the picked day first (25-12-2001),
        // in Arabic-Indic digits on an Arabic build (٢٥-١٢-٢٠٠١), and some
        // builds send it exactly as shown; read that order in the base and
        // hand the profile feature Y-m-d. (Editing the profile module
        // itself breaks its signed hash and refuses profile + voice_rooms.)
        $birthday = $this->input('birthday');
        if (is_string($birthday)) {
            $ascii = strtr(trim($birthday), [
                '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
                '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
                '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
                '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
            ]);
            if (preg_match('/\A(\d{1,2})[-\/](\d{1,2})[-\/](\d{4})\z/D', $ascii, $m) === 1) {
                $this->merge(['birthday' => sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1])]);
            } elseif ($ascii !== trim($birthday)) {
                $this->merge(['birthday' => $ascii]);
            }
        }
    }

    public function authorize()
    {
        return true;
    }

    public function rules()
    {
        $own = [
            'gender' => ['nullable', 'integer', 'in:0,1'],
            'name' => ['sometimes', 'nullable', 'string', 'max:50'],
            'notification_id' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];

        return $own + ProfileUpdateParts::rules($this->user(), $this, $own);
    }
}

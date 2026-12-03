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

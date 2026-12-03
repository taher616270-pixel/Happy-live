<?php

namespace App\Http\Requests\Api\V1\Auth;

use App\Traits\RequestTrait;
use Illuminate\Foundation\Http\FormRequest;

class LoginRequest extends FormRequest
{
    use RequestTrait;

    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize()
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules()
    {
        // `type` is text: an array there is a refusal (400), never a conversion error, and no method is looked up for it.
        $rules = ['type' => ['sometimes', 'nullable', 'string', 'max:64']];
        $type = $this->input('type');

        // A method that is registered (email + password in the base, extensions' own) states its own rules.
        $method = is_string($type) ? app(\App\Support\Auth\AuthMethodRegistry::class)->find($type) : null;

        if ($method !== null) {
            $rules = $method->loginRules($this) + $rules;
        }
        $rules['notification_id'] = ['sometimes', 'nullable', 'string', 'max:255'];
        $rules['device_token'] = ['sometimes', 'nullable', 'string', 'max:255'];

        return $rules;

    }

}

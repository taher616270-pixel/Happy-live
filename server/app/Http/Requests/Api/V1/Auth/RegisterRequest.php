<?php

namespace App\Http\Requests\Api\V1\Auth;

use App\Traits\RequestTrait;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class RegisterRequest extends FormRequest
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
        // The method named by `type` states its own sign-up rules (an old app names none: the add-on that owns that case answers).
        // A method that is not installed or switched off is not found; the route then refuses it as an invalid login method.
        // `type` is text: an array there is a refusal (400), never a conversion error, and no method is looked up for it.
        $type = $this->input('type');
        $method = ($type === null || is_string($type)) ? app(\App\Support\Auth\AuthMethodRegistry::class)->findForRequest($type) : null;
        $rules = $method !== null ? $method->registerRules($this) : [];
        $rules['type'] ??= ['sometimes', 'nullable', 'string', 'max:64'];

        $rules['lat'] = ['sometimes', 'numeric', 'between:-90,90'];
        $rules['long'] = ['sometimes', 'numeric', 'between:-180,180'];
        $rules['iso'] = ['sometimes', 'string', 'size:2'];

        $rules['notification_id'] = ['sometimes', 'nullable', 'string', 'max:255'];
        $rules['device_token'] = ['sometimes', 'nullable', 'string', 'max:255'];

        return $rules;
    }


}

<?php

namespace Modules\Chat\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Chat\Support\MessageTypes;

class ChatStoreRequest extends FormRequest
{
    public function authorize()
    {
        return true;
    }

    public function messages(): array
    {
        return [
            'type.in' => __('This kind of message is not supported'),
            'message.required_without_all' => __('A message cannot be empty'),
        ];
    }

    public function rules()
    {
        return [
            'user_id'    => ['required', 'exists:users,id'],
            'message'    => array_merge(['nullable', 'string', 'required_without_all:file,video_name,forward_of'], MessageTypes::bodyRules($this->input('type')), [new \Modules\Chat\Support\MessageLength()]),
            'type'       => ['nullable', 'string', Rule::in(MessageTypes::accepted())],
            'message_id' => 'nullable|exists:chat_messages,id',
            'forward_of' => ['nullable', 'integer', 'exists:chat_messages,id'],
            'duration' => ['nullable', 'regex:/^[0-9:.]{1,20}$/'],
        ];
    }
}

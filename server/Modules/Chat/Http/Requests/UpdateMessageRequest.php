<?php

namespace Modules\Chat\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateMessageRequest extends FormRequest
{
    public function authorize()
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $inAddress = $this->route('Chat_Message');
        if (! $this->filled('message_id') && is_numeric($inAddress)) {
            $this->merge(['message_id' => (int) $inAddress]);
        }
    }

    public function messages(): array
    {
        return ['message.required' => __('A message cannot be empty')];
    }

    public function rules()
    {
        return [
            'message_id' => 'required|exists:chat_messages,id',
            'message' => ['required', 'string', new \Modules\Chat\Support\MessageLength()],
        ];
    }
}

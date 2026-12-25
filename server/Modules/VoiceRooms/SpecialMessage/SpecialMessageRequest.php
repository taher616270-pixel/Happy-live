<?php

namespace Modules\VoiceRooms\SpecialMessage;

use App\Traits\RequestTrait;
use Illuminate\Foundation\Http\FormRequest;

class SpecialMessageRequest extends FormRequest
{
    /** a special message is one line of a flying banner, and it is broadcast to every open room: bounded */
    public const MAX_LENGTH = 200;

    use RequestTrait;

    public function authorize()
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'message' => ['required', 'string', 'max:' . self::MAX_LENGTH],
            'room_id' => ['required', 'exists:rooms,id'],
        ];
    }
}

<?php

namespace Modules\VoiceRooms\Domain\DTO;
use Illuminate\Support\Facades\Auth;
use Modules\VoiceRooms\Domain\DTO\DataTransferObject;

class RoomJobClass extends DataTransferObject
{

    /**
     * @var string
     */
    public int $user_id;

    /**
     * @var ?string
     */
    public ?int $room_id;
    public ?string $data;
    public ?string $type;
    public ?float $coins;
    public ?string $job_key = null;



    /**
     * @inheritDoc
     */
    public static function fromRequest($request): DataTransferObject
    {
        return new self([
             'name' => optional($request)['name'],
             'email_parser_ref' => optional($request)['email_parser'],
             'is_default' => (int) optional($request)['is_default'],
             'created_by' => Auth::user()?->id,
        ]);
    }


}

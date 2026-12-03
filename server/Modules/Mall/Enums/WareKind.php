<?php

namespace Modules\Mall\Enums;

/** What a ware type IS (voice-room/meow-live-backend#735): a thing the user wears, or a behaviour the server switches on. */
enum WareKind: string
{
    /** has a ware, a pack and a place in the bag */
    case Item = 'item';

    /** a flag on a VIP level, read from PrivilegeGate: no ware, no picture, no pack */
    case Behaviour = 'behaviour';
}

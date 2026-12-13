<?php

namespace Modules\AgencyApp\Support;

/** The two values of users.type_user / users.is_host the agencies feature writes: an ordinary account and a host that belongs to an agency. */
final class UserHostType
{
    public const REGULAR = 0;
    public const HOST = 1;
}

<?php

namespace Modules\Wallet\Enum;

enum UserTypeEnum: string
{
    const AGENCY = 'agency';
    const USER = 'user';
    const COUNTRY = 'country';
    const REGION = 'region';
    const SUB_COUNTRY = 'sub_country';
    const SUB_REGION = 'sub_region';
    const ADMIN = 'admin';
    const SHIPPING_SUPER_ADMIN = 'shipping_super_admin';
}

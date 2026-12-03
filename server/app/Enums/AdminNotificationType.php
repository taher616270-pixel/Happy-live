<?php

namespace App\Enums;

enum AdminNotificationType: string
{
    case NEW_USER = 'new_user';
    case SYSTEM = 'system';
    case WARNING = 'warning';
    case ACCOUNT_DELETED = 'account_deleted';
    case PUSH_UNHEALTHY = 'push_unhealthy';
    case BAN_APPLIED = 'ban_applied';
}

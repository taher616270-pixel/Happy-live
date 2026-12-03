<?php

namespace App\Enums;

/**
 * The permission type the base owns: the platform admin's. Every other account / permission type is its panel's, named by the feature
 * that registers the panel (AuthenticateWeb::registerPortal 'types'); a type no panel registered owns nothing and is closed.
 */
enum PermissionType: string
{
    case ADMIN = 'admin';
}

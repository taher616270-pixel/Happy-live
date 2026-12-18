<?php

namespace Tests\Feature\Rbac\Fixtures;

/** Takes authorize() from a parent of the app's own (not the vendor's): it still authorizes itself. */
final class InheritsAuthorizeAction extends BaseAuthorizingAction
{
}

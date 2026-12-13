<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Services\Agencies;

/** a deletion of an agency that may not happen, in the admin's words; nothing was changed */
final class AgencyDeletionRefused extends \RuntimeException
{
}

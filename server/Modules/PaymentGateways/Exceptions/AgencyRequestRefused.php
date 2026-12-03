<?php

namespace Modules\PaymentGateways\Exceptions;

/** A charging agency's top-up or withdraw request (or the admin's verdict on it) that must not go through: nothing was written. */
final class AgencyRequestRefused extends \DomainException
{
    public function __construct(public readonly string $reason, public readonly int $status = 422, array $context = [])
    {
        parent::__construct(__('paymentgateways::api_responses.agency_request_' . $reason, $context));
    }
}

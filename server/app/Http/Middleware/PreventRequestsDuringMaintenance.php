<?php

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\PreventRequestsDuringMaintenance as Middleware;

class PreventRequestsDuringMaintenance extends Middleware
{
    /**
     * The URIs that should be reachable while maintenance mode is enabled.
     *
     * The deploy puts the site in maintenance mode around a migration (`artisan down`). The entries
     * below are SERVER-TO-SERVER calls from a third party. They are exempt because an answer from this app is a decision the
     * provider acts on (a third-party service that gets a 503 may give up, or retry on a schedule we do not control), and none of
     * them reads a table or column the earnings rename touches.
     *
     * Being reachable moves the risk, it does not remove it: what protects the data while the deploy is running is how each
     * handler behaves, so every entry must hold two properties and tests/Feature/Security pins them where a test exists:
     *   1. a RETRY is harmless: the credit is claimed under a row lock and the state is re-read under it, or by a durable order
     *      table. Reviewed per provider;
     *   2. a FAILURE is not a success: the handler answers non-2xx after logging, so the provider redelivers
     *      ("delivered, never retry" on a 200 would lose a credit after a lock wait timeout).
     * Each one also authenticates itself (a signature or a shared secret, in the middleware named beside it).
     *
     * Keep the list minimal and exact: a wildcard would exempt the user routes next to them. The user-facing return
     * pages of the same providers are NOT here. A callback whose handler is not idempotent enough to be reachable mid-deploy
     * (a guard written after the commit, not atomic, lost on a cache flush) is NOT exempted: the provider retries on a 503.
     *
     * @var array<int, string>
     */
    protected $except = [
        // third-party callbacks belong to the feature that receives them: each adds its URI to App\Support\MaintenanceExcept
    ];

    /** the base's own list and the ones features added (MaintenanceExcept) */
    public function getExcludedPaths()
    {
        return array_values(array_unique(array_merge($this->except, \App\Support\MaintenanceExcept::all())));
    }
}

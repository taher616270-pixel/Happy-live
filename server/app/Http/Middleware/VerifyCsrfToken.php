<?php

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken as Middleware;

class VerifyCsrfToken extends Middleware
{
    /**
     * The URIs that should be excluded from CSRF verification.
     *
     * @var array<int, string>
     */
    protected $except = [
        '__debugbar/screen',
        'admin/_handle_action_',
    ];

    /** The base's own list plus what the features registered (csrf.except); same matching as the vendor's. */
    protected function inExceptArray($request)
    {
        $this->except = array_values(array_unique(array_merge(
            $this->except,
            array_column(\App\Admin\Support\PanelSlots::all('csrf.except'), 'path')
        )));

        return parent::inExceptArray($request);
    }
}

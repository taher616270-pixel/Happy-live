<?php

namespace Tests\Feature\Rbac\Fixtures;

use Illuminate\Contracts\Support\Renderable;

/** What a screen hands to modal()/expand(): the panel's executor builds it by its name and renders it for a row key. */
final class ProbeRenderable implements Renderable
{
    public function render($key = null)
    {
        return 'probe:' . $key;
    }
}

<?php

namespace Tests\Feature\Rbac\Fixtures;

use Encore\Admin\Widgets\Form;
use Illuminate\Http\Request;

/** A widget form a screen posts to the panel's `_handle_form_`: nothing to validate, answers with a marker. */
final class ProbeForm extends Form
{
    public function handle(Request $request)
    {
        return response('form-ran');
    }
}

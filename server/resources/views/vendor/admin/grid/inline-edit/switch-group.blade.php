{{-- $grid->column(...)->switchGroup([...]) on the kit (audit K1): one row per field, its label and the kit switch of inline-edit/switch (saved by
     panel-kit.js [data-ajax-toggle]); the engine's displayer wraps the rows in a <table>. --}}
<tr class="ie-switch-row">
    <td><span class="pnl-label">{{ $label }}</span></td>
    <td>@include('admin::grid.inline-edit.switch', ['key' => $key, 'resource' => $resource, 'name' => $name, 'states' => $states, 'checked' => $checked, 'label' => $label])</td>
</tr>

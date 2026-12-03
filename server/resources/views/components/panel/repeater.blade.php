{{-- A list of rows the admin grows, shortens and orders (docs/PANEL-UI-KIT.md): the ONE way a panel form takes "many of the same thing"
     (the fields of a withdrawal method, the levels of a target, the sections of a form). A page never builds its own add-row button or its own blank rows.
     name = the field name (letters, digits, _ : the rows post as name[0][key], name[1][key]... in the order they are on screen). fields = what a row holds:
     [['key' => 'name', 'type' => 'text', 'label' => ..., 'maxlength' => 191, 'required' => true, 'translate' => ['table' => 't', 'field' => 'name']],
      ['key' => 'type', 'type' => 'select', 'label' => ..., 'options' => [value => label]],
      ['key' => 'amount', 'type' => 'number', 'label' => ..., 'min' => 0, 'step' => '0.01'],
      ['key' => 'id', 'type' => 'hidden']]. A text field is ONE box in the default language; translate (the row needs an id) adds the link to the translation page.
     rows = the saved rows (old input wins after a failed save); it starts with min rows (default one) and never shows fewer. max = the most rows (none by default).
     The controller keeps the rows with App\Support\Panel\RepeaterRows::from($request->input(name), [keys]). --}}
@props(['name', 'fields', 'rows' => [], 'label' => null, 'hint' => null, 'addLabel' => null, 'min' => 1, 'max' => null, 'id' => null])
@php
    $id ??= 'rep-' . preg_replace('/[^a-z0-9_-]+/i', '-', $name);
    $min = max(1, (int) $min);
    $rows = array_values((array) old($name, $rows));
    while (count($rows) < $min) {
        $rows[] = [];
    }
    $blank = [];
    foreach ($fields as $f) {
        $blank[$f['key']] = $f['default'] ?? '';
    }
@endphp
<div {{ $attributes->class(['pnl-repeater']) }} id="{{ $id }}" data-repeater data-name="{{ $name }}" data-min="{{ $min }}" @if ($max) data-max="{{ (int) $max }}" @endif>
    @if ($label !== null && $label !== '')
        <span class="pnl-label">{{ $label }}</span>
    @endif
    @if ($hint !== null && $hint !== '')
        <span class="pnl-hint">{{ $hint }}</span>
    @endif
    <ol class="pnl-repeater__rows" data-repeater-rows>
        @foreach ($rows as $i => $row)
            <x-panel.repeater-row :name="$name" :fields="$fields" :row="$row" :index="$i" :id="$id" />
        @endforeach
    </ol>
    <template data-repeater-template>
        <x-panel.repeater-row :name="$name" :fields="$fields" :row="$blank" index="__INDEX__" :id="$id" />
    </template>
    <div class="pnl-repeater__foot">
        <x-panel.button variant="secondary" size="sm" icon="fa fa-plus" data-repeater-add>{{ $addLabel ?? __('Add') }}</x-panel.button>
    </div>
</div>

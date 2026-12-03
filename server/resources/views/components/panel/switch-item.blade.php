{{-- A switch row of a panel form (docs/PANEL-UI-KIT.md): title, a line of description, the switch at the end.
     The input keeps its id (the page scripts listen on it) and its name/value when it posts with a form. --}}
@props(['id', 'label', 'description' => null, 'checked' => false, 'name' => null, 'value' => '1', 'disabled' => false])
<div {{ $attributes->class(['pnl-switchrow']) }}>
    <div>
        <label class="pnl-switchrow__t" for="{{ $id }}">{{ $label }}</label>
        @if ($description !== null && $description !== '')
            <div class="pnl-switchrow__d">{{ $description }}</div>
        @endif
    </div>
    <label class="pnl-switch">
        <input type="checkbox" id="{{ $id }}" @if ($name) name="{{ $name }}" value="{{ $value }}" @endif @checked($checked) @disabled($disabled) role="switch" aria-checked="{{ $checked ? 'true' : 'false' }}">
        <i aria-hidden="true"></i>
    </label>
</div>

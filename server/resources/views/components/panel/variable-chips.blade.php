{{-- The variables a text may use, as buttons above its fields (docs/PANEL-UI-KIT.md): a click puts the {variable} where the cursor is in the last field the admin
     touched inside the same [data-var-scope] (the tab pane); the tooltip says what it stands for. variables = [name => meaning]. Written by public/js/panel-kit.js. --}}
@props(['variables' => [], 'label' => null])
@if ($variables)
    <div {{ $attributes->class(['pnl-varchips']) }} data-var-chips>
        <span class="pnl-varchips__label">{{ $label ?? __('Available variables') }}</span>
        @foreach ($variables as $name => $meaning)
            <button type="button" dir="ltr" class="pnl-varchip" data-insert="{{ '{' . $name . '}' }}" @if ($meaning) title="{{ $meaning }}" @endif><bdi dir="ltr">{{ '{' . $name . '}' }}</bdi></button>
        @endforeach
    </div>
@endif

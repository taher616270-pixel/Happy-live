{{-- Every text-like laravel-admin field (text, email, url, password, mobile, ip, decimal, currency, icon, color, date, datetime, time) on the kit
     (form engine): pnl-input in a kit field. The decorative icon laravel-admin puts before every input is left out; a prepend that says something
     (a currency sign) stays as the addon. A date keeps a wrapper for its picker and shows the calendar icon at the end. --}}
@php
    $kit = \App\Admin\Form\KitField::props(get_defined_vars(), $errors ?? null);
    $isDate = str_contains((string) $prepend, 'fa-calendar') || str_contains((string) $prepend, 'fa-clock');
    $addon = ! $isDate && \App\Admin\Form\KitField::meaningfulAddon($prepend);
@endphp
<x-panel.field :label="$kit['label']" :for="$kit['for']" :hint="$kit['hint']" :error="$kit['error']" :required="$kit['required']" :hide-label="$kit['hideLabel']">
    @if ($isDate)
        <div class="pnl-dateinput"><input {!! \App\Admin\Form\KitField::attrs($attributes, 'pnl-input', $label) !!} /><i class="fa {{ str_contains((string) $prepend, 'fa-clock') ? 'fa-clock-o' : 'fa-calendar' }}" aria-hidden="true"></i></div>
    @elseif ($addon || $append || isset($btn))
        <div class="pnl-group">
            @if ($addon)<span class="pnl-addon">{!! $prepend !!}</span>@endif
            <input {!! \App\Admin\Form\KitField::attrs($attributes, 'pnl-input', $label) !!} />
            @if ($append)<span class="pnl-addon pnl-addon--end">{!! $append !!}</span>@endif
            @isset($btn){!! $btn !!}@endisset
        </div>
    @else
        <input {!! \App\Admin\Form\KitField::attrs($attributes, 'pnl-input', $label) !!} />
    @endif
</x-panel.field>

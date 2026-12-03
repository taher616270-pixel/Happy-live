@php
    \App\Admin\Support\GridFind::requested((string) $label, (string) $name['start']);
    \App\Admin\Support\GridFind::requested((string) $label, (string) $name['end']);
@endphp
<div class="filter-field">
    <label>{{$label}}</label>
    <div class="filter-field__control">
        <div class="pnl-between">
            <input type="text" class="pnl-input {{$id['start']}}" placeholder="{{$label}}" name="{{$name['start']}}" value="{{ request()->input("{$column}.start", \Illuminate\Support\Arr::get($value, 'start')) }}">
            <span class="pnl-between__sep" aria-hidden="true">-</span>
            <input type="text" class="pnl-input {{$id['end']}}" placeholder="{{$label}}" name="{{$name['end']}}" value="{{ request()->input("{$column}.end", \Illuminate\Support\Arr::get($value, 'end')) }}">
        </div>
    </div>
</div>

{{-- A text filter. With an operator list (contains / equals / starts with ...) the operator is a kit select posted as {id}_group (the index the grid reads),
     in front of the input; without one it is just the input. --}}
@php
    $__ops = collect($group ?: []);
    $__picked = request("{$id}_group");
    $__picked = $__ops->has($__picked) ? $__picked : $__ops->keys()->first();
@endphp
@if ($__ops->isNotEmpty())
<div class="pnl-opfilter">
    <div class="pnl-selectwrap"><select name="{{ $id }}_group" class="pnl-select" aria-label="{{ __('Operator') }}">
        @foreach ($__ops as $index => $item)
            <option value="{{ $index }}" @selected((string) $index === (string) $__picked)>{{ $item['label'] }}</option>
        @endforeach
    </select></div>
    <input type="{{ $type }}" class="pnl-input {{ $id }}" placeholder="{{$placeholder}}" name="{{$name}}" value="{{ request($name, $value) }}">
</div>
@else
<input type="{{ $type }}" class="pnl-input {{ $id }}" placeholder="{{$placeholder}}" name="{{$name}}" value="{{ request($name, $value) }}">
@endif

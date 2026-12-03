{{-- A date filter (the picker plugin binds to the id). With an operator list the operator is a kit select posted as {id}_group. --}}
@php
    $__ops = collect($group ?: []);
    $__picked = request("{$id}_group");
    $__picked = $__ops->has($__picked) ? $__picked : $__ops->keys()->first();
@endphp
<div class="pnl-opfilter">
    @if ($__ops->isNotEmpty())
        <div class="pnl-selectwrap"><select name="{{ $id }}_group" class="pnl-select" aria-label="{{ __('Operator') }}">
            @foreach ($__ops as $index => $item)
                <option value="{{ $index }}" @selected((string) $index === (string) $__picked)>{{ $item['label'] }}</option>
            @endforeach
        </select></div>
    @endif
    <input class="pnl-input" id="{{$id}}" placeholder="{{$label}}" name="{{$name}}" value="{{ request($name, $value) }}" autocomplete="off">
</div>

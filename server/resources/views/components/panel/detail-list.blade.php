{{-- Label/value pairs (docs/PANEL-UI-KIT.md, design: the panel kit, detail-list/SPEC.md) in place of label/value tables and inline
     .profile-row markup. items = list of [label, value, kind?] or ['label' => .., 'value' => .., 'kind' => ..]; columns 1 | 2 | 3 (2 under 1100,
     1 under 720 with the label above the value). kind: text (default) | number (LTR, tabular) | id (LTR + a copy button) | badge (value = [text, tone])
     | datetime (a Carbon moment, written by KitDate) | link (value = [text, url]) | bool (a check + Yes / a cross + No) | long (starts at the line start, 3 lines at most) | html (an Htmlable the caller built).
     null or '' is drawn as a muted dash, never 0 or "null". Every value is escaped; the slot adds rows of the page's own. --}}
@props(['items' => [], 'columns' => 1])
@php $columns = in_array((int) $columns, [2, 3], true) ? (int) $columns : 1; @endphp
<dl {{ $attributes->class(['pnl-dl', 'pnl-dl--' . $columns => $columns > 1]) }}>
    @foreach ($items as $item)
        @php
            [$label, $value, $kind] = array_is_list($item) ? $item + [null, null, 'text'] : [$item['label'] ?? '', $item['value'] ?? null, $item['kind'] ?? 'text'];
            $blank = $value === null || $value === '' || $value === [];
        @endphp
        <div @class(['pnl-dl__row', 'span-all' => $kind === 'long'])>
            <dt>{{ $label }}</dt>
            @if ($blank && $kind !== 'bool')
                <dd class="is-empty">—</dd>
            @elseif ($kind === 'number')
                <dd><bdi dir="ltr" class="pnl-num">{{ is_numeric($value) && (int) $value == $value ? number_format((int) $value) : $value }}</bdi></dd>
            @elseif ($kind === 'datetime')
                <dd>{!! \App\Admin\Support\KitDate::html($value) !!}</dd>
            @elseif ($kind === 'id')
                <dd><bdi dir="ltr" class="pnl-num">{{ $value }}</bdi><button type="button" class="pnl-dl__copy" data-copy="{{ $value }}" aria-label="{{ __('Copy') }}"><i class="fa fa-clone" aria-hidden="true"></i></button></dd>
            @elseif ($kind === 'badge')
                @php [$text, $tone] = (array) $value + [null, 'neutral']; @endphp
                <dd><x-panel.badge :tone="$tone">{{ $text }}</x-panel.badge></dd>
            @elseif ($kind === 'link')
                @php [$text, $url] = (array) $value + [null, null]; @endphp
                <dd>@if ($safeUrl = \App\Admin\Support\SafeUrl::of($url))<a href="{{ $safeUrl }}">{{ $text }}</a>@else{{ $text }}@endif</dd>
            @elseif ($kind === 'bool')
                <dd>@if ($value)<i class="fa fa-check-circle pnl-dl__yes" aria-hidden="true"></i> {{ __('Yes') }}@else<i class="fa fa-times-circle pnl-dl__no" aria-hidden="true"></i> {{ __('No') }}@endif</dd>
            @elseif ($kind === 'html' && $value instanceof \Illuminate\Contracts\Support\Htmlable)
                <dd>{!! $value->toHtml() !!}</dd>
            @elseif ($kind === 'long')
                <dd class="is-long">{{ $value }}</dd>
            @else
                <dd>{{ $value }}</dd>
            @endif
        </div>
    @endforeach
    {{ $slot }}
</dl>

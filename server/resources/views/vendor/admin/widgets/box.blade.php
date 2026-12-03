{{-- A laravel-admin box (Encore\Admin\Widgets\Box: a titled widget form, a dashboard block, a feature's panel; form engine) drawn as the kit card:
     title and tools in the head, the content in the body, the footer in the foot. The box's own id and data attributes are kept; its AdminLTE
     classes are not. --}}
@php $attrs = preg_replace('/\bclass="[^"]*"/', 'class="pnl-card pnl-boxcard"', (string) $attributes, 1, $replaced); @endphp
<div {!! $replaced ? $attrs : 'class="pnl-card pnl-boxcard" ' . $attrs !!}>
    @if ($title || $tools)
        <div class="pnl-card__head">
            <div class="pnl-card__heading"><h3 class="pnl-card__title">{{ $title }}</h3></div>
            @if ($tools)
                <div class="pnl-actions">@foreach ($tools as $tool){!! $tool !!}@endforeach</div>
            @endif
        </div>
    @endif
    <div class="pnl-card__body">{!! $content !!}</div>
    @if ($footer)
        <div class="pnl-card__foot">{!! $footer !!}</div>
    @endif
</div>
@if (trim((string) $script) !== '')
<script>
    {!! $script !!}
</script>
@endif

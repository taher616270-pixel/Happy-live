{{--
    One row of a laravel-admin Show page on the kit's label / value list (see show/panel). The vendor view printed $content with {{ }} / {!! !!},
    which only takes a string, so any array-cast column on a Show page (items.key_json, categories.title, ...) was a 500: an array is shown as
    its JSON, always escaped. An empty value is the kit's muted dash.
--}}
@php
    if (is_array($content)) {
        $content = json_encode($content, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        $escape = true;
    }
    if ($content instanceof \DateTimeInterface) {
        $content = $content->format('Y-m-d H:i:s');
    }
    if ((is_string($content) || $content instanceof \Stringable) && ($dated = \App\Admin\Support\PanelDate::cell((string) $content)) !== (string) $content) {
        $content = $dated;
        $escape = false;
    }
    $blank = trim(html_entity_decode(strip_tags((string) $content), ENT_QUOTES, 'UTF-8'), " \t\n\r\0\x0B\xC2\xA0") === '';
@endphp
<div class="pnl-dl__row">
    <dt>{{ $label }}</dt>
    @if ($blank)
        <dd class="is-empty">—</dd>
    @else
        <dd>@if ($escape){{ $content }}@else{!! $content !!}@endif</dd>
    @endif
</div>

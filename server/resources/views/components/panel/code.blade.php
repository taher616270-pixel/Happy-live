{{-- Code, keys, URLs, JSON, .env lines (docs/PANEL-UI-KIT.md, design: the panel kit, code/SPEC.md): always monospace and LTR, even inside an
     Arabic sentence. Inline (default): <code class="pnl-code">. block: a bordered box with the kind on top (lang: JSON, .env, cURL) and a copy button
     (copy, on by default for a block); wrap breaks long lines (env, tokens) instead of scrolling. A secret is not shown here (x-panel.secret-input).
     The text is the `text` prop (escaped here) or the slot (escaped by the page with {{ }}). --}}
@props(['text' => null, 'block' => false, 'lang' => null, 'copy' => null, 'wrap' => false])
@php
    $value = $text ?? new \Illuminate\Support\HtmlString(trim((string) $slot));
    $copy ??= (bool) $block;
@endphp
@if ($block)
<div {{ $attributes->class(['pnl-codeblock', 'is-wrap' => $wrap]) }}>
    @if ($lang || $copy)
        <div class="pnl-codeblock__head">
            <span>{{ $lang }}</span>
            @if ($copy)<button type="button" class="pnl-copy" data-copy="{{ $value }}"><i class="fa fa-clone" aria-hidden="true"></i><span>{{ __('Copy') }}</span></button>@endif
        </div>
    @endif
    <pre>{{ $value }}</pre>
</div>
@else
<code {{ $attributes->class(['pnl-code']) }}>{{ $value }}</code>
@endif

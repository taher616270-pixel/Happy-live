{{-- A file or an image (docs/PANEL-UI-KIT.md, design: the panel kit, color-file-fields/SPEC.md): a dashed drop zone over the file input ("Choose a
     file or drop it here" + the limits in `hint`), is-drag while a file is dragged over it, the chosen files as rows (name LTR, size, remove) and, for
     images, the current pictures as 96px thumbs (files = [url => removeName], a list of urls, or a list of ['url' => .., 'remove' => name, 'delete' =>
     ['url' => .., 'data' => [..]]]: a removeName draws a remove button that posts that name, a delete one sends that request when it is clicked).
     accept and max (bytes) are checked in the browser before the upload (public/js/panel-kit.js) and again by the server; the messages come from here
     in the panel language. multiple allows several files (name[]). --}}
@props(['name', 'id' => null, 'label' => null, 'accept' => null, 'multiple' => false, 'image' => false, 'files' => [], 'hint' => null, 'max' => null, 'error' => null, 'required' => false, 'compact' => false, 'disabled' => false])
@php
    $id ??= 'file-' . preg_replace('/[^a-z0-9_-]+/i', '-', $name);
    $accept ??= $image ? 'image/*' : null;
    $hasError = $error !== null && $error !== '';
    // Latin names, numbers and units in a hint (PNG, 4 MB) are one left-to-right run, so a right-to-left sentence never turns them round ("MB 4")
    $hintHtml = $hint === null || $hint === '' ? '' : preg_replace_callback('/&#?\w+;|[A-Za-z0-9]+(?:[ .,\/x×-]+[A-Za-z0-9]+)*/u', fn ($m) => $m[0][0] === '&' ? $m[0] : '<bdi dir="ltr">' . $m[0] . '</bdi>', e($hint));
    $words = ['too_big' => __('The file is larger than the limit'), 'bad_type' => __('This file type is not supported'), 'remove' => __('Remove')];
@endphp
<div {{ $attributes->class(['pnl-field', 'pnl-filefield', 'is-error' => $hasError]) }} data-file-field @if ($max) data-max="{{ (int) $max }}" @endif data-words="{{ json_encode($words, JSON_UNESCAPED_UNICODE) }}">
    @if ($label !== null && $label !== '')
        <span class="pnl-label" id="{{ $id }}-label">{{ $label }}@if ($required)<span class="req" aria-hidden="true">*</span>@endif</span>
    @endif
    @if ($compact)
        {{-- compact (modals, drawers): one 56px zone; empty = tile + text + hint, chosen = preview + name + size + remove (public/js/panel-kit.js swaps them, no second row) --}}
        <label @class(['pnl-upload', 'pnl-upload--compact', 'is-error' => $hasError, 'is-disabled' => $disabled]) for="{{ $id }}">
            <span class="pnl-up-empty">
                <span class="pnl-up-tile" aria-hidden="true"><i class="fa fa-cloud-upload"></i></span>
                <span class="pnl-up-text"><span class="pnl-up-t"><b>{{ __('Choose a file') }}</b> {{ __('or drop it here') }}</span>@if ($hintHtml !== '')<span class="pnl-hint" id="{{ $id }}-d">{!! $hintHtml !!}</span>@endif</span>
            </span>
            <span class="pnl-up-chosen" hidden>
                <span class="pnl-up-prev" data-file-prev aria-hidden="true"></span>
                <span class="pnl-up-text"><span class="pnl-up-name" dir="ltr" data-file-name></span><span class="pnl-up-sub" data-file-sub></span></span>
                <button type="button" class="pnl-up-x" data-file-clear aria-label="{{ __('Remove') }}"><i class="fa fa-times" aria-hidden="true"></i></button>
            </span>
            <input type="file" class="pnl-sr" id="{{ $id }}" name="{{ $name }}{{ $multiple ? '[]' : '' }}" @if ($accept) accept="{{ $accept }}" @endif @if ($multiple) multiple @endif @if ($required && ! $files) required @endif @disabled($disabled) @if ($label) aria-labelledby="{{ $id }}-label" @endif @if ($hasError) aria-invalid="true" @endif @if ($hint || $hasError) aria-describedby="{{ trim(($hint ? $id . '-d ' : '') . ($hasError ? $id . '-e' : '')) }}" @endif>
        </label>
        <span class="pnl-sr" aria-live="polite" data-file-live></span>
    @else
    <label @class(['pnl-upload', 'is-error' => $hasError]) for="{{ $id }}">
        <i class="fa fa-cloud-upload" aria-hidden="true"></i>
        <span><b>{{ __('Choose a file') }}</b> {{ __('or drop it here') }}</span>
        @if ($hintHtml !== '')<span class="pnl-hint">{!! $hintHtml !!}</span>@endif
        <input type="file" class="pnl-sr" id="{{ $id }}" name="{{ $name }}{{ $multiple ? '[]' : '' }}" @if ($accept) accept="{{ $accept }}" @endif @if ($multiple) multiple @endif @if ($required && ! $files) required @endif @if ($label) aria-labelledby="{{ $id }}-label" @endif>
    </label>
    @endif
    <div class="pnl-files" data-file-list hidden></div>
    @if ($files)
        <div class="pnl-thumbs">
            @foreach ($files as $key => $url)
                @php
                    [$src, $remove, $delete] = is_array($url) ? [$url['url'] ?? null, $url['remove'] ?? null, $url['delete'] ?? null] : (is_int($key) ? [$url, null, null] : [$key, $url, null]);
                    $removeAttrs = $delete ? 'data-file-delete="' . e(json_encode($delete)) . '"' : ($remove ? 'name="' . e($remove) . '" value="1"' : null);
                @endphp
                @continue (! $src)
                @if ($image)
                    <div class="pnl-thumb"><img src="{{ $src }}" alt="" loading="lazy">
                        @if ($removeAttrs)<button type="button" {!! $removeAttrs !!} data-file-remove aria-label="{{ __('Remove') }}"><i class="fa fa-times" aria-hidden="true"></i></button>@endif
                    </div>
                @else
                    <div class="pnl-file"><span class="pnl-file__ic" aria-hidden="true"><i class="fa fa-file-o"></i></span><div><a class="pnl-file__name" dir="ltr" href="{{ \App\Admin\Support\SafeUrl::of($src) }}" target="_blank" rel="noopener">{{ basename(parse_url((string) $src, PHP_URL_PATH) ?: (string) $src) }}</a></div>
                        @if ($removeAttrs)<button type="button" class="pnl-btn pnl-btn--ghost pnl-btn--icon pnl-btn--sm" {!! $removeAttrs !!} data-file-remove aria-label="{{ __('Remove') }}"><i class="fa fa-times" aria-hidden="true"></i></button>@else<span></span>@endif
                    </div>
                @endif
            @endforeach
        </div>
    @endif
    @if ($hasError)
        <span class="pnl-error" id="{{ $id }}-e" role="alert"><i class="fa fa-exclamation-circle" aria-hidden="true"></i>{{ $error }}</span>
    @endif
</div>

{{-- One long text in several languages (docs/PANEL-UI-KIT.md, design: the panel kit, lang-tabs/SPEC.md): system pages, notification and mail
     templates. Never for a short field (one field, the language comes from the translation system). One textarea per language
     (name[code]) in one framed field, one visible at a time; each tab names the language in its own script with a dot (filled / empty) and the bar
     counts the filled ones. A textarea writes in its language's direction, not the panel's. The first language is the required one; the others fall
     back to it when empty (the hint says so). languages = [code => name] (default: the enabled languages, native names), values = [code => text],
     errors = [code => message] (the first language with an error opens), names = [code => input name] when a screen keeps one column per language
     (default name[code]). Slot "tools": an optional button at the end of the bar (translate with AI). --}}
@props(['name', 'label' => null, 'languages' => null, 'values' => [], 'errors' => [], 'hint' => null, 'id' => null, 'names' => []])
@php
    $languages ??= \App\Models\Language::nativeNames();
    $id ??= 'lang-' . preg_replace('/[^a-z0-9_-]+/i', '-', $name);
    $values = is_array($values) ? $values : (json_decode((string) $values, true) ?: []);
    $inputName = fn (string $code) => $names[$code] ?? $name . '[' . $code . ']';
    $oldKey = fn (string $code) => isset($names[$code]) ? $names[$code] : $name . '.' . $code;
    $first = array_key_first($languages);
    $open = collect(array_keys($languages))->first(fn ($code) => ! empty($errors[$code])) ?? $first;
    $filled = count(array_filter(array_keys($languages), fn ($code) => trim((string) old($oldKey($code), $values[$code] ?? '')) !== ''));
@endphp
<div {{ $attributes->class(['pnl-field', 'span-2', 'is-error' => array_filter($errors)]) }} data-lang-tabs data-count="{{ __(':done of :total filled') }}">
    @if ($label !== null && $label !== '')
        <span class="pnl-label" id="{{ $id }}-label">{{ $label }}<span class="req" aria-hidden="true">*</span></span>
    @endif
    <div class="pnl-lang">
        <div class="pnl-lang__bar" role="tablist" @if ($label) aria-labelledby="{{ $id }}-label" @endif>
            @foreach ($languages as $code => $languageName)
                @php $has = trim((string) old($oldKey($code), $values[$code] ?? '')) !== ''; @endphp
                <button type="button" role="tab" id="{{ $id }}-tab-{{ $code }}" aria-controls="{{ $id }}-{{ $code }}" aria-selected="{{ $code === $open ? 'true' : 'false' }}" @class(['pnl-lang__tab', 'is-done' => $has, 'is-error' => ! empty($errors[$code])]) lang="{{ $code }}"><i class="pnl-lang__dot" aria-hidden="true"></i>{{ $languageName }}</button>
            @endforeach
            <span class="pnl-lang__sp"></span>
            <span class="pnl-lang__count" aria-live="polite">{{ __(':done of :total filled', ['done' => $filled, 'total' => count($languages)]) }}</span>
            @isset($tools){{ $tools }}@endisset
        </div>
        @foreach ($languages as $code => $languageName)
            <textarea id="{{ $id }}-{{ $code }}" name="{{ $inputName($code) }}" role="tabpanel" aria-labelledby="{{ $id }}-tab-{{ $code }}" lang="{{ $code }}" dir="{{ \App\Models\Language::isRtl($code) ? 'rtl' : 'ltr' }}" @if ($code !== $open) hidden @endif @if ($code === $first) required @endif>{{ old($oldKey($code), $values[$code] ?? '') }}</textarea>
        @endforeach
    </div>
    <span class="pnl-hint">{{ $hint ?? __('Every language left empty shows the :language text.', ['language' => $languages[$first] ?? '']) }}</span>
    @foreach ($languages as $code => $languageName)
        @if (! empty($errors[$code]))
            <span class="pnl-error" role="alert"><i class="fa fa-exclamation-circle" aria-hidden="true"></i>{{ $languageName }}: {{ $errors[$code] }}</span>
        @endif
    @endforeach
</div>

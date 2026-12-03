{{-- Privacy policy and About us: one text, in the visitor's language (the page's own text with the fallback: his language, the default
     language, English, Arabic), written by the panel and served to the app by VersionController@settings. Rendered here so the public URL and
     the in-app screen can never show different text. --}}
@extends('public.layout', [
    'htmlLang' => $textLang ?? app()->getLocale(),
    'htmlDir'  => \App\Models\Language::isRtl($textLang ?? app()->getLocale()) ? 'rtl' : 'ltr',
])

@section('content')
    @php
        // The panel documents these fields as "plain text or HTML". Text written
        // as paragraphs must keep its line breaks; markup must render as markup.
        $render = fn ($v) => preg_match('/<[a-z][\s\S]*>/i', $v) ? $v : nl2br(e($v));
    @endphp

    @if (filled($text))
        <section>
            <div class="body">{!! $render($text) !!}</div>
        </section>
    @else
        <p class="empty">{{ __('This page has not been published yet.') }}</p>
    @endif
@endsection

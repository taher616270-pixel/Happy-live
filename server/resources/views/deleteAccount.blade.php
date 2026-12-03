{{-- Public account-deletion page. Google Play requires a reachable URL that
     explains what deleting an account does and how to ask for it. The prose is
     the same for every deployment, so it lives in the language files rather
     than in settings, and is shown in the visitor's language only; only the brand and the reasons vary, and both of those
     come from the panel. --}}
@extends('public.layout', [
    'pageTitle' => __('Delete your account'),
    'htmlLang' => filled($pageText ?? null) ? ($textLang ?? app()->getLocale()) : app()->getLocale(),
    'htmlDir'  => \App\Models\Language::isRtl(filled($pageText ?? null) ? ($textLang ?? app()->getLocale()) : app()->getLocale()) ? 'rtl' : 'ltr',
])

@section('content')
    @php
        // The page's own text (Settings > Pages) replaces the built-in prose once an admin writes one.
        $render = fn ($v) => preg_match('/<[a-z][\s\S]*>/i', $v) ? $v : nl2br(e($v));
        $ownText = filled($pageText ?? null);
    @endphp
    @if ($ownText)
        <section><div class="body">{!! $render($pageText) !!}</div></section>
    @else
    <p class="warn">
        <strong>{{ __('delete_account_page_warn_strong') }}</strong> {{ __('delete_account_page_warn_rest') }}
    </p>

    <section>
        <h3>{{ __('delete_account_page_happens_now_title') }}</h3>
        <p>{{ __('delete_account_page_happens_now_body') }}</p>

        <h3>{{ __('delete_account_page_data_title') }}</h3>
        <p>{!! __('delete_account_page_data_body_1') !!}</p>
        <p>{{ __('delete_account_page_data_body_2') }}</p>

        <h3>{{ __('delete_account_page_how_title') }}</h3>
        <ol>
            <li>{{ __('delete_account_page_how_step_1', ['brand' => $brand]) }}</li>
            <li>{!! __('delete_account_page_how_step_2') !!}</li>
            <li>{!! __('delete_account_page_how_step_3') !!}</li>
            <li>{{ __('delete_account_page_how_step_4') }}</li>
        </ol>
        <p>{!! __('delete_account_page_contact_body', ['url' => e(url('/privacy-policy'))]) !!}</p>

        <h3>{{ __('delete_account_page_before_title') }}</h3>
        <p>{{ __('delete_account_page_before_body') }}</p>
    </section>
    @endif

    @if (isset($data) && count($data))
        <section>
            <h2>{{ __('delete_account_page_reasons_title') }}</h2>
            <ul class="reasons">
                @foreach ($data as $item)
                    <li>
                        @if (!empty($item->image))
                            <img src="{{ getImagePath($item->image) }}" alt="">
                        @endif
                        <span>{{ \App\Support\I18n\Translated::of($item, 'title') }}</span>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
@endsection

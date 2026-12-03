{{-- How a push notification looks on a phone (docs/PANEL-UI-KIT.md): the lock-screen card with the app's name, the title, the text and an optional
     picture, beside the form that writes it. live: the preview follows the form's fields while the admin types - appName / appIcon: the app's name and logo (null: the ones the send uses - CustomNotification::appNameOrBrand and getAppLogo); sources names the form fields
     (['title' => 'title', 'body' => 'content', 'image' => 'img', 'link' => 'url'] = key => the field's name); an empty field shows the
     placeholder. Static (live false): title, body, image (a URL) and link are drawn as they are. Every text is escaped. --}}
@props(['title' => '', 'body' => '', 'image' => null, 'link' => null, 'appName' => null, 'appIcon' => null, 'live' => false, 'sources' => []])
@php
    $image = \App\Admin\Support\SafeUrl::of($image);
    $appName = $appName ?? (\App\Helpers\CustomNotification::appNameOrBrand() ?: __('Your app'));
    $appIcon = \App\Admin\Support\SafeUrl::of($appIcon ?? getAppLogo());
    $titleHint = __('Notification title');
    $bodyHint = __('The text of the notification appears here');
@endphp
<figure {{ $attributes->class(['pnl-notifprev']) }} @if ($live) data-notifprev @foreach ($sources as $part => $field) data-src-{{ $part }}="{{ $field }}" @endforeach data-hint-title="{{ $titleHint }}" data-hint-body="{{ $bodyHint }}" @endif>
    <div class="pnl-notifprev__phone" aria-hidden="true">
        <div class="pnl-notifprev__clock"><bdi dir="ltr">9:41</bdi></div>
        <div class="pnl-notifprev__card">
            <div class="pnl-notifprev__head">
                <span class="pnl-notifprev__icon">@if ($appIcon)<img src="{{ $appIcon }}" alt="">@else<i class="fa fa-bell"></i>@endif</span>
                <b>{{ $appName }}</b>
                <span>{{ __('now') }}</span>
            </div>
            <div class="pnl-notifprev__title @if ($title === '') is-hint @endif" data-np="title">{{ $title !== '' ? $title : $titleHint }}</div>
            <div class="pnl-notifprev__body @if ($body === '') is-hint @endif" data-np="body">{{ $body !== '' ? $body : $bodyHint }}</div>
            <img class="pnl-notifprev__img" data-np="image" alt="" @if ($image) src="{{ $image }}" @else hidden @endif>
        </div>
    </div>
    <figcaption>
        {{ __('Preview on a phone') }}
        @if ($link || $live)<span class="pnl-notifprev__link" data-np="link" @if (! $link) hidden @endif><i class="fa fa-link" aria-hidden="true"></i> <bdi dir="ltr">{{ $link }}</bdi></span>@endif
    </figcaption>
</figure>

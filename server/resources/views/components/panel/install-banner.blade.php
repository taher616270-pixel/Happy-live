{{-- The "install the panel as an app" banner (PWA). Hidden until the kit's script decides to show it: where the browser offers an install (Chrome, Edge, Android) it has an
     Install button; on an iPhone or iPad Safari, which has none, it says how (Share, then Add to Home Screen). Never shown inside the installed app, and it follows a fixed schedule from the first time this browser saw it:
     every visit for 5 days, once a day until day 15, then once every 5 days. The script also registers the service worker (sw, scope), which keeps nothing in a cache. --}}
@props(['sw' => null, 'scope' => null, 'preview' => false, 'ios' => false])
<div {{ $attributes->class(['pnl-install', 'pnl-install--preview' => $preview]) }} @unless ($preview) data-install-banner data-sw="{{ $sw }}" data-scope="{{ $scope }}" hidden @endunless role="region" aria-label="{{ __('Install the app') }}">
    <span class="pnl-install__icon" aria-hidden="true"><i class="fa fa-download"></i></span>
    <div class="pnl-install__text">
        <strong>{{ __('Install the app') }}</strong>
        <p data-install-android @if ($preview && $ios) hidden @endif>{{ __('Open the panel from your home screen or desktop, in its own window.') }}</p>
        <p data-install-ios @unless ($preview && $ios) hidden @endunless>
            <b>{{ __('Share') }}</b>
            <i class="fa fa-long-arrow-right pnl-install__arrow" aria-hidden="true"></i>
            <b>{{ __('Add to Home Screen') }}</b>
        </p>
    </div>
    <x-panel.button variant="primary" size="sm" icon="fa fa-download" data-install-go :hidden="$preview && $ios">{{ __('Install') }}</x-panel.button>
    <x-panel.button variant="ghost" size="icon" icon="fa fa-times" data-install-close>{{ __('Not now') }}</x-panel.button>
</div>

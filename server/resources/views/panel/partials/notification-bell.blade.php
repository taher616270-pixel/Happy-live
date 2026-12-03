{{-- The notification bell of every panel that has one (design: the panel kit, notifications/SPEC.md): the kit popover under the
     header button - head with a three-dots menu ("Mark all as read", then "Notification Settings" when the page passes $settingsUrl), the list,
     "Show all notifications" in the foot (always there) - and a red badge on the bell with the unread count (99+ above that); a live one
     also rings (public/sounds/notify.wav, after the first click) and shows a corner toast that opens it. An empty list hides both actions. On a phone it is fixed under the header, 8px from each side. The page includes
     it with its own data: $api (urls; the admin one also webPush and ignoreTypes), $settingsUrl (optional), $realtime (Pusher channel, event, recipientId, or null for a bell live through Firebase Web Push), $gridUrl ("Show all") and $firebase (its
     device-registration module, relative to public/). Behaviour: public/js/modal.js; open / close / Escape: the kit's .pnl-pop. --}}
<li class="pnl-bell" id="notificationsDropdown">
    <div class="pnl-pop" data-pop data-bell>
        <button type="button" class="pnl-hbtn" aria-haspopup="dialog" aria-expanded="false" aria-label="{{ __('Notifications') }}" data-label="{{ __('Notifications') }}" data-label-unread="{{ __('Notifications (:count unread)') }}">
            <i class="fa fa-bell-o" aria-hidden="true"></i><span class="dot" id="notificationsCount" hidden></span>
        </button>
        <div class="pnl-notif" role="dialog" aria-label="{{ __('Notifications') }}">
            <div class="pnl-notif__head">
                <h3>{{ __('Notifications') }}</h3>
                <div class="pnl-notif__acts">
                    <button type="button" class="pnl-btn pnl-btn--ghost pnl-btn--sm" id="markAllReadBtn" hidden><i class="fa fa-check-double" aria-hidden="true"></i>{{ __('Mark all as read') }}</button>
                    @if (! empty($settingsUrl))
                        <div class="pnl-notif__more" data-bell-more>
                            <button type="button" class="pnl-btn pnl-btn--ghost pnl-btn--icon pnl-btn--sm" aria-haspopup="menu" aria-expanded="false" aria-label="{{ __('Actions') }}" data-bell-more-btn><i class="fa fa-ellipsis-v" aria-hidden="true"></i></button>
                            <div class="pnl-menu" role="menu">
                                <a href="{{ $settingsUrl }}" role="menuitem"><i class="fa fa-cog" aria-hidden="true"></i>{{ __('Notification Settings') }}</a>
                            </div>
                        </div>
                    @endif
                </div>
            </div>
            <div class="pnl-notif__list" id="notificationsContent" aria-busy="true">
                @foreach (range(1, 3) as $row)
                    <div class="pnl-notif__item" aria-hidden="true"><span class="pnl-skel pnl-skel--circle pnl-notif__skelic"></span><div class="pnl-notif__txt"><span class="pnl-skel pnl-skel--line"></span><span class="pnl-skel pnl-skel--line"></span></div></div>
                @endforeach
            </div>
            <div class="pnl-notif__state" id="notificationsFailed" hidden>
                <i class="fa fa-exclamation-circle" aria-hidden="true"></i>
                <b>{{ __('Could not load notifications') }}</b>
                <button type="button" class="pnl-btn pnl-btn--secondary pnl-btn--sm" data-bell-retry>{{ __('Retry') }}</button>
            </div>
            <div class="pnl-notif__foot" data-bell-enable-box hidden>
                <button type="button" class="pnl-btn pnl-btn--primary" data-bell-enable><i class="fa fa-bell" aria-hidden="true"></i>{{ __('Allow browser notifications') }}</button>
            </div>
            <div class="pnl-notif__foot" id="notificationsFoot">
                <a href="{{ $gridUrl }}" class="pnl-btn pnl-btn--secondary" id="loadMoreBtn">{{ __('Show all notifications') }}</a>
            </div>
        </div>
    </div>
</li>
<script>
    window.NOTIFICATIONS_API = Object.assign(@json($api, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG), { realtime: @json($realtime, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG), soundUrl: @json(asset('sounds/notify.wav')) });
</script>
@include('admin.partials.panel-i18n')
<script src="{{ asset_versioned('js/modal.js') }}"></script>
<script type="module" src="{{ asset_versioned($firebase) }}"></script>

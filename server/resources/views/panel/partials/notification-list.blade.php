{{-- The rows of the notification bell (fetched by public/js/modal.js into the kit popover): one row per notification - a tone icon, the title, two
     lines of text, the time - the unread ones tinted with a dot on the start edge; nothing to show = the empty state (the popover then hides its
     actions). A notification carries the values its text names beyond the requester (translation_params). Each panel passes its link enum, its row handler (clickHandler: the name of a window function public/js/modal.js calls with the
     row's id and data-url - no inline handler, so nothing from a row is ever read as script) and its "unknown" key.
     The classes notification-item / unread stay: the panels' row handlers mark a row read by them. --}}
@forelse ($notifications as $notif)
    @php
        $data = is_array($notif->data) ? $notif->data : json_decode($notif->data, true);
        $title = __("{$notif->title}") ?: $notif->title;
        $message = __("{$notif->message}", array_merge([
            'name' => $data['requested_by'] ?? __($unknownKey),
            'id' => $data['requested_by_id'] ?? 0,
        ], is_array($data['translation_params'] ?? null) ? $data['translation_params'] : []));
        $previewUrl = $data['preview_url'] ?? null;
        if ($previewUrl && ($enum = $linkEnum::tryFrom($previewUrl))) {
            $previewUrl = $enum->url($data);
        }
    @endphp
    <div @class(['pnl-notif__item', 'notification-item', 'unread' => ! $notif->is_read]) role="button" tabindex="0" data-id="{{ $notif->id }}" data-url="{{ $previewUrl }}" @if (! empty($clickHandler)) data-handler="{{ $clickHandler }}" @endif>
        <span class="pnl-notif__ic" aria-hidden="true"><i class="fa fa-bell-o"></i></span>
        <span class="pnl-notif__txt">
            <span class="pnl-notif__title">{{ $title }}</span>
            <span class="pnl-notif__body">{{ $message }}</span>
            <span class="pnl-notif__time">{{ $notif->created_at->diffForHumans() }}</span>
        </span>
    </div>
@empty
    <div class="pnl-notif__state" data-bell-empty>
        <i class="fa fa-bell-slash-o" aria-hidden="true"></i>
        <b>{{ __('You are all caught up') }}</b>
        <span>{{ __('New notifications will show up here.') }}</span>
    </div>
@endforelse

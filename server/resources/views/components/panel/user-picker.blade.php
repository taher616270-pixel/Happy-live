{{-- Choose a user by the UID the app shows (docs/PANEL-UI-KIT.md): the admin types the UID, the picture, name and UID of that person appear beside it so he
     knows it is the right one, and the form posts users.id in a hidden field next to the typed UID. The server re-checks the pair with the rule
     App\Admin\Rules\PanelUser, so an id posted by hand is refused. name: the hidden field (users.id); the typed UID is posted as {name}_uid · id · placeholder ·
     selected: a User (or a user id) the form starts with · required · url: the lookup (default the panel's). panel-kit.js runs it. Put it inside <x-panel.field>. --}}
@props(['name', 'id' => null, 'placeholder' => null, 'selected' => null, 'required' => false, 'url' => null])
@php
    $id = $id ?: $name;
    $uidName = \App\Admin\Rules\PanelUser::uidFieldOf($name);
    $url = \App\Admin\Support\SafeUrl::of($url ?: admin_url('panel-user-lookup')) ?? '';
    $user = $selected instanceof \App\Models\User ? $selected : (is_numeric($selected) ? \App\Models\User::find((int) $selected) : null);
    $card = $user ? \App\Admin\Support\PanelUserLookup::card($user) : null;
    $typed = old($uidName, $card['uid'] ?? '');
    $hidden = old($name, $card['id'] ?? '');
@endphp
<div {{ $attributes->class(['pnl-userpick']) }} data-user-picker="{{ $url }}" data-t-loading="{{ __('Looking for the user...') }}" data-t-missing="{{ __('No user has this UID. Check the number in the app.') }}" data-t-error="{{ __('Could not check the UID now. Try again in a moment.') }}">
    <input type="hidden" name="{{ $name }}" value="{{ $hidden }}" data-up-id>
    <input type="text" class="pnl-input" id="{{ $id }}" name="{{ $uidName }}" value="{{ $typed }}" dir="ltr" autocomplete="off" inputmode="text" maxlength="64"
           aria-describedby="{{ $id }}-card" data-up-uid placeholder="{{ $placeholder ?? __('Type the UID') }}" @required($required)>
    <div class="pnl-userpick__card" id="{{ $id }}-card" data-up-card aria-live="polite" @if (! $card) hidden @endif>
        @if ($card)
            <span class="pnl-av">@if ($card['avatar'])<img src="{{ $card['avatar'] }}" alt="" loading="lazy">@else{{ mb_strtoupper(mb_substr($card['name'] !== '' ? $card['name'] : '?', 0, 1)) }}@endif</span>
            <span class="pnl-userpick__who"><strong>{{ $card['name'] }}</strong><span dir="ltr">UID {{ $card['uid'] }}</span></span>
        @endif
    </div>
</div>

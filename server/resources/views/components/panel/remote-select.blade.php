{{-- A select that searches a url while you type (docs/PANEL-UI-KIT.md): the panel's one picker for "choose a user / an account / a record out of thousands".
     url: the search endpoint · name · id · placeholder · query: the search parameter (default q) · params: fixed parameters sent with every search ·
     min: characters before it searches · selected: [id, text] it starts with · from: [parameter => css selector]: parameters read from another field at search time (a type select beside it) · avatar: a url with __PATH__ where the picture path goes (each row shows its `avatar` before the name) · avatar-fallback: the picture of a row without one · with-uid: add the person's uid to the text (name - uid) · send-selected: the parameter that carries the value it holds now (for an endpoint that keeps it in the list) · required. panel-kit.js turns it into the picker; inside a modal the list
     opens in the modal. window.PanelRemoteSelect.reset(el) / .set(el, id, text) are for a screen that needs to clear or fill it. --}}
@props(['url', 'name', 'id' => null, 'placeholder' => null, 'query' => 'q', 'params' => [], 'min' => 0, 'selected' => null, 'required' => false, 'sendSelected' => null, 'withUid' => false, 'avatar' => null, 'avatarFallback' => null, 'from' => []])
@php
    $id = $id ?: $name;
    $url = \App\Admin\Support\SafeUrl::of($url) ?? '';
@endphp
<select {{ $attributes->class(['pnl-select', 'pnl-w-full']) }} id="{{ $id }}" name="{{ $name }}" data-remote-select="{{ $url }}" data-q="{{ $query }}" data-min="{{ (int) $min }}"
        @if ($params) data-params="{{ json_encode($params, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) }}" @endif
        @if ($from) data-from="{{ json_encode($from, JSON_HEX_TAG | JSON_HEX_AMP) }}" @endif
        @if ($avatar) data-avatar-url="{{ $avatar }}" data-avatar-fallback="{{ $avatarFallback }}" @endif
        @if ($withUid) data-with-uid="1" @endif
        @if ($sendSelected) data-send-selected="{{ $sendSelected }}" @endif
        @if ($placeholder !== null) data-placeholder="{{ $placeholder }}" @endif
        @if ($selected) data-selected-id="{{ $selected[0] }}" data-selected-text="{{ $selected[1] ?? $selected[0] }}" @endif
        @required($required)></select>

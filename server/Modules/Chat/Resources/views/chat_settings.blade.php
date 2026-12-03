{{-- Chat settings: one page of tabs (x-panel.tab-page). The chat's own tabs are General (the limit for someone who is not a friend), Media (kinds of file and
     their sizes) and, when the customer service add-on is there, the Administration contact. An add-on adds its tab through the PanelSlots place
     `chat_settings.tab`, so no add-on has a settings page of its own. --}}
@include('chat::partials.needs_pusher')
@php
    $tabs = [
        'general' => ['label' => __('General'), 'icon' => 'fa fa-sliders', 'view' => 'chat::settings.general', 'view_data' => ['maxMessage' => $maxMessage, 'unlimited' => $unlimited, 'pinLimit' => $pinLimit]],
        'media' => ['label' => __('Media'), 'icon' => 'fa fa-file-image-o', 'view' => 'chat::settings.media', 'view_data' => ['allowedKinds' => $allowedKinds, 'fileMb' => $fileMb, 'videoMb' => $videoMb, 'maxMb' => $maxMb, 'forwardPerMinute' => $forwardPerMinute, 'editWindow' => $editWindow, 'linkPreview' => $linkPreview]],
    ];
    if ($showContact) {
        $tabs['contact'] = ['label' => __('Administration contact'), 'icon' => 'fa fa-headphones', 'view' => 'chat::settings.contact', 'view_data' => ['contactName' => $contactName, 'contactImage' => $contactImage]];
    }
@endphp
<x-panel.tab-page place="chat_settings.tab" :label="__('Chat Settings')" :base="$tabs" />

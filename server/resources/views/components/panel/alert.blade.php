{{-- The panel's inline notice (docs/PANEL-UI-KIT.md). tone info (default) | success | warning | danger, each with its own icon so the icon and the
     tint always say the same thing (an info notice never wears a warning triangle); icon overrides it. A field's error goes under the field
     (<x-panel::field :error>), a failed save's list in <x-panel::error-summary>, never here. --}}
@props(['tone' => 'info', 'icon' => null])
@php
    $tone = in_array($tone, ['success', 'warning', 'danger'], true) ? $tone : 'info';
    $icon ??= ['info' => 'fa fa-info-circle', 'success' => 'fa fa-check-circle', 'warning' => 'fa fa-exclamation-triangle', 'danger' => 'fa fa-exclamation-circle'][$tone];
@endphp
<div {{ $attributes->class(['pnl-alert', 'pnl-alert--' . $tone => $tone !== 'info']) }} role="{{ $tone === 'danger' || $tone === 'warning' ? 'alert' : 'status' }}"><i class="{{ $icon }}" aria-hidden="true"></i><span>{{ $slot }}</span></div>

{{-- The panel's dialog (docs/PANEL-UI-KIT.md, design: the panel kit). Centred card over a scrim, a bottom sheet on a phone. size sm 400 | md 560
     (default) | lg 800; variant confirm (a tone icon + a title + a sentence, 420) | image (one picture on a dark scrim); tone default | danger | warning.
     Open it with any element carrying data-modal="<id>" or window.adminModal.open('<id>'); close with [data-modal-close], the scrim or Escape
     (public/js/panel-kit.js). A destructive confirm does not close on the scrim. --}}
@props(['id', 'title' => '', 'size' => 'md', 'variant' => 'default', 'tone' => 'default', 'icon' => null, 'open' => false])
@php
    $variant = in_array($variant, ['confirm', 'image'], true) ? $variant : 'default';
    $tone = in_array($tone, ['danger', 'warning'], true) ? $tone : 'default';
    $icon = $icon ?: ($tone === 'danger' ? 'fa fa-trash' : ($tone === 'warning' ? 'fa fa-exclamation-triangle' : 'fa fa-question'));
@endphp
<div {{ $attributes->class(['pnl-modal', 'pnl-modal--sm' => $size === 'sm', 'pnl-modal--lg' => $size === 'lg', 'pnl-modal--confirm' => $variant === 'confirm', 'pnl-modal--image' => $variant === 'image', 'pnl-modal--' . $tone => $tone !== 'default', 'is-open' => (bool) $open])->merge(['id' => $id, 'role' => $variant === 'confirm' ? 'alertdialog' : 'dialog', 'aria-modal' => 'true', 'aria-labelledby' => $id . '-title', 'hidden' => $open ? null : 'hidden', 'data-sticky' => $tone === 'danger' ? '1' : null]) }}>
    <div class="pnl-modal__scrim" data-modal-close></div>
    <div class="pnl-modal__panel">
        @if ($variant === 'confirm')
            <div class="pnl-modal__body">
                <span class="pnl-modal__ic" aria-hidden="true"><i class="{{ $icon }}"></i></span>
                <div class="pnl-modal__msg"><h3 id="{{ $id }}-title">{{ $title }}</h3><p>{{ $slot }}</p></div>
            </div>
        @elseif ($variant === 'image')
            <button type="button" class="pnl-btn pnl-btn--ghost pnl-btn--icon pnl-modal__close" data-modal-close aria-label="{{ __('Close') }}"><i class="fa fa-times" aria-hidden="true"></i></button>
            <span class="pnl-sr" id="{{ $id }}-title">{{ $title }}</span>
            {{ $slot }}
        @else
            <div class="pnl-modal__head">
                <h3 class="pnl-modal__title" id="{{ $id }}-title">{{ $title }}</h3>
                <button type="button" class="pnl-btn pnl-btn--ghost pnl-btn--icon" data-modal-close aria-label="{{ __('Close') }}"><i class="fa fa-times" aria-hidden="true"></i></button>
            </div>
            <div class="pnl-modal__body">{{ $slot }}</div>
        @endif
        @isset($foot)
            <div class="pnl-modal__foot">{{ $foot }}</div>
        @endisset
    </div>
</div>

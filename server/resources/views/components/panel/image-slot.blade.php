{{-- One picture the admin can replace (docs/PANEL-UI-KIT.md): a title, the picture as it is now (the slot: markup the caller drew, e.g. GridImage), a "Default"
     badge while the picture is not an upload of its own, a file button (name = the input) and, for an upload, a reset button that submits the form with
     the id resetForm (after a confirm). hint: a line under it. srLabel: text for screen readers only. Several sit in .pnl-imgslots. --}}
@props(['label', 'name', 'isDefault' => false, 'resetForm' => null, 'hint' => null, 'srLabel' => null])
<div {{ $attributes->class(['pnl-imgslot']) }}>
    <div class="pnl-imgslot__title">{{ $label }}@if ($srLabel) <span class="pnl-sr">{{ $srLabel }}</span>@endif</div>
    <div class="pnl-imgslot__preview">
        {{ $slot }}
        @if ($isDefault)<x-panel.badge tone="accent" class="pnl-imgslot__badge">{{ __('Default') }}</x-panel.badge>@endif
    </div>
    <div class="pnl-imgslot__actions">
        <label class="pnl-btn pnl-btn--secondary pnl-btn--sm"><input class="pnl-sr" type="file" name="{{ $name }}" accept="image/*"><span>{{ __('Choose file') }}</span></label>
        @if (! $isDefault && $resetForm)
            <button type="submit" form="{{ $resetForm }}" class="pnl-btn pnl-btn--ghost pnl-btn--sm" onclick="return confirm({!! \Illuminate\Support\Js::from(__('Go back to the default picture? The uploaded file will be deleted.')) !!})">{{ __('Use the default') }}</button>
        @endif
    </div>
    @if ($hint)<small class="pnl-hint">{{ $hint }}</small>@endif
</div>

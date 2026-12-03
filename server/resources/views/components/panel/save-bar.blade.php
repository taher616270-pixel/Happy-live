{{-- The sticky save bar at the end of a panel form (docs/PANEL-UI-KIT.md, design: the panel kit, form-engine/SPEC.md): the state on the start
     side ("Unsaved changes" once a field changes, "Saving…" while it goes; leaving a changed page asks first), Cancel, and Save as a split button whose
     menu offers "Save and keep editing" / "Save and add another" (after-save = 1 | 2, the values laravel-admin reads; the old checkboxes are gone). submit / icon: the main button's text and icon
     ("Send" on a page that sends, "Save" by default); without a cancel link and with more=false the bar has the one button.
     more: true (both) | false (none) | a list of 'edit' and/or 'new'. message: a line shown before anything changes. attached: the bar closes the
     card right before it (a settings page: one form = one card and its bar) instead of running across the page's foot. --}}
@props(['cancel' => null, 'message' => null, 'more' => true, 'attached' => false, 'submit' => null, 'icon' => 'fa fa-check'])
@php $more = $more === true ? ['edit', 'new'] : ($more === false || $more === null ? [] : (array) $more); @endphp
<div {{ $attributes->class(['pnl-savebar', 'pnl-savebar--attached' => $attached]) }} data-savebar data-dirty="{{ __('Unsaved changes') }}" data-saving="{{ __('Saving…') }}" data-leave="{{ __('You have unsaved changes. Leave this page?') }}">
    <div class="pnl-savebar__msg" aria-live="polite">@if ($message !== null && $message !== '')<i class="fa fa-info-circle" aria-hidden="true"></i><span>{{ $message }}</span>@endif</div>
    <div class="pnl-actions">
        @if ($cancel)
            <a class="pnl-btn pnl-btn--secondary" href="{{ \App\Admin\Support\SafeUrl::of($cancel) }}">{{ __('Cancel') }}</a>
        @endif
        <div class="pnl-split">
            <button type="submit" class="pnl-btn pnl-btn--primary"><i class="{{ $icon }}" aria-hidden="true"></i><span>{{ $submit ?? __('Save') }}</span></button>
            @if ($more)
                <div class="pnl-pop" data-pop>
                    <button type="button" class="pnl-btn pnl-btn--primary" aria-haspopup="menu" aria-expanded="false" aria-label="{{ __('More save options') }}"><i class="fa fa-chevron-up" aria-hidden="true"></i></button>
                    <div class="pnl-menu is-up" role="menu">
                        @if (in_array('edit', $more, true))<button type="submit" name="after-save" value="1" role="menuitem">{{ __('Save and keep editing') }}</button>@endif
                        @if (in_array('new', $more, true))<button type="submit" name="after-save" value="2" role="menuitem">{{ __('Save and add another') }}</button>@endif
                    </div>
                </div>
            @endif
        </div>
    </div>
</div>

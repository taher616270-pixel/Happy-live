{{-- One look's screenshot (light and dark, small, opens full size in the kit lightbox) or the sentence that there is none. --}}
@php $__s = \Modules\Themes\Services\ThemeShots::pick($point, $look, $template ?? null); @endphp
@if ($__s === null && ! empty($preview))
    <span class="thg-shot"><button type="button" class="thg-shot__btn" data-pnl-lightbox="{{ asset($preview) }}" data-close-label="{{ __('Close') }}" title="{{ __('Open full size') }}" aria-label="{{ __('Open full size') }}"><img src="{{ asset($preview) }}" alt="{{ $alt ?? '' }}" loading="lazy"></button></span>
@elseif ($__s === null)
    <span class="thg-none">{{ __('No screenshot') }}</span>
@else
    <span class="thg-shot">
        @foreach (['light' => __('Light'), 'dark' => __('Dark')] as $__m => $__l)
            @if ($__s[$__m])<button type="button" class="thg-shot__btn" data-pnl-lightbox="{{ $__s[$__m] }}" data-close-label="{{ __('Close') }}" title="{{ $__l }}: {{ __('Open full size') }}" aria-label="{{ $__l }}: {{ __('Open full size') }}"><img src="{{ $__s[$__m] }}" alt="{{ $alt ?? '' }} ({{ $__l }})" loading="lazy"></button>@endif
        @endforeach
    </span>
@endif

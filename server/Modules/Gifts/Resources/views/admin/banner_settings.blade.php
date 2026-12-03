{{-- Gift Settings, "Gift banner": from what coin value a gift draws a strip, and the default strip (owner 2026-11-11). The strips by range are their own screen. --}}
@php($currentImage = trim((string) ($bannerDefaultImage ?? '')))
<form action="{{ admin_url('gift-settings/banner') }}" method="POST" enctype="multipart/form-data">
    @csrf
    <x-panel.form-section :title="__('Gift banner')" :description="__('A costly gift draws a strip across the app. Its look: the sender\'s VIP strip, else the strip of the range the gift is worth (Gift banner ranges), else this default one.')" icon="fas fa-image" :columns="1">
        <x-panel.field :label="__('Show the banner from (coins)')" for="total_gift_price" :hint="__('A gift worth less than this draws no banner. Empty means 2000.')">
            <input type="text" inputmode="numeric" class="pnl-input" id="total_gift_price" dir="ltr" name="total_gift_price" value="{{ $bannerThresholdValue ?? '' }}">
        </x-panel.field>
        @if ($currentImage !== '')
            <x-panel.field :label="__('Default banner')">
                <img src="{{ getImagePath($currentImage) }}" alt="" class="pnl-imgslot__preview">
            </x-panel.field>
        @else
            <x-panel.field :label="__('Default banner')">
                <b class="pnl-hint">{{ __('The banner the app carries is drawn.') }}</b>
            </x-panel.field>
        @endif
        <x-panel.field :label="__('Upload a default banner')" for="gift_banner_default">
            <input type="file" id="gift_banner_default" name="gift_banner_default" accept="image/*,.svga,.mp4,.webp" class="pnl-input">
        </x-panel.field>
        <x-panel.field :label="__('Banner type')" for="gift_banner_default_type">
            <select class="pnl-input" id="gift_banner_default_type" name="gift_banner_default_type">
                @foreach (\Modules\AnimatedMedia\Support\AnimatedMedia::formOptions([\Modules\Gifts\Http\Controllers\Web\GiftBannerRangeController::TYPE]) as $value => $label)
                    <option value="{{ $value }}" @selected(($bannerDefaultType ?? 'image') === (string) $value)>{{ $label }}</option>
                @endforeach
            </select>
        </x-panel.field>
        @if ($currentImage !== '')
            <x-panel.field :label="__('Back to the banner the app carries')" for="gift_banner_default_reset">
                <input type="checkbox" id="gift_banner_default_reset" name="gift_banner_default_reset" value="1">
            </x-panel.field>
        @endif
        <x-slot:foot><button type="submit" class="pnl-btn pnl-btn--primary">{{ __('save') }}</button></x-slot:foot>
    </x-panel.form-section>
</form>

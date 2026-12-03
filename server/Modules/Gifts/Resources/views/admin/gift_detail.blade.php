@php
    /** @var \Modules\Gifts\Entities\Gift $gift */
    /** @var int $uses how many units of this gift were sent, counted from the log of what was sent */
    $iconPath = getImagePath($gift->img) ?: null;
    $animationPath = getImagePath($gift->show_img) ?: null;
    $animation2Path = getImagePath($gift->show_img2) ?: null;
    $category = $gift->category;
    $categoryName = $category ? \Modules\Gifts\Entities\GiftCategory::adminTitle($category->title, '-') : '-';
    $vip = $gift->vip;
    $title = \App\Support\I18n\Translated::of($gift, 'name') ?: '-';
    $badges = array_values(array_filter([
        $gift->enable ? [__('Enabled'), 'success'] : [__('Disabled'), 'danger'],
        $gift->image_type ? [strtoupper($gift->image_type), 'neutral'] : null,
        $gift->music_gift ? [__('Music Gift'), 'neutral'] : null,
        $vip ? ['VIP ' . $gift->vip_level, 'warning'] : null,
    ]));
@endphp

{{-- the head: the name, the state, the buttons --}}
<x-panel.profile-header variant="square" :title="$title" :avatar="$iconPath ?: asset('images/image.png')"
    :meta="[['fa fa-hashtag', 'ID #' . $gift->id, true]]"
    :badges="$badges">
    <x-slot:actions>
        <a href="{{ admin_url('gifts?filter=' . ($gift->gift_category_id ?? 'all')) }}" class="pnl-btn pnl-btn--secondary"><i class="fa fa-arrow-left" aria-hidden="true"></i> {{ __('Back to List') }}</a>
        <a href="{{ admin_url('gifts/' . $gift->id . '/edit') }}" class="pnl-btn pnl-btn--primary"><i class="fa fa-pencil" aria-hidden="true"></i> {{ __('Edit') }}</a>
    </x-slot:actions>
</x-panel.profile-header>

{{-- the figures --}}
<x-panel.stat-grid size="sm">
    <x-panel.stat-card :label="__('Price')" :value="number_format((int) ($gift->price ?? 0))" icon="fa fa-diamond" tone="warning" />
    <x-panel.stat-card :label="__('Times sent')" :value="number_format((int) ($uses ?? 0))" icon="fa fa-line-chart" tone="info" />
    <x-panel.stat-card :label="__('Sort Order')" :value="$gift->sort ?? '-'" icon="fa fa-sort-numeric-asc" tone="accent" />
    <x-panel.stat-card :label="__('Category')" :value="$categoryName" icon="fa fa-folder-open" tone="success" />
</x-panel.stat-grid>

{{-- the two pictures of the gift, each in its own small card --}}
<div class="pnl-cardgrid">
    <x-panel.card :title="__('Thumbnail Image')" icon="fa fa-image">
        @if($iconPath)
            {!! \App\Admin\Support\GridImage::product($iconPath, 'gift_icon_' . $gift->id, \App\Admin\Support\GridImage::KIND_AUTO, \App\Admin\Support\GridImage::SIZE_MD) !!}
        @else
            <x-panel.empty icon="fa fa-picture-o" :title="__('No image')" />
        @endif
    </x-panel.card>

    <x-panel.card :title="__('Animation')" icon="fa fa-play-circle">
        @if($gift->image_type)
            <x-slot:actions><x-panel.badge>{{ strtoupper($gift->image_type) }}</x-panel.badge></x-slot:actions>
        @endif
        @if($animationPath)
            {!! \App\Admin\Support\GridImage::product($animationPath, 'gift_animation_' . $gift->id, \App\Admin\Support\GridImage::KIND_AUTO, \App\Admin\Support\GridImage::SIZE_LG) !!}
        @else
            <x-panel.empty icon="fa fa-film" :title="__('No animation')" />
        @endif
    </x-panel.card>

    @if($animation2Path)
        <x-panel.card :title="__('Second animation')" icon="fa fa-clone">
            {!! \App\Admin\Support\GridImage::product($animation2Path, 'gift_animation2_' . $gift->id, \App\Admin\Support\GridImage::KIND_AUTO, \App\Admin\Support\GridImage::SIZE_LG) !!}
        </x-panel.card>
    @endif
</div>

{{-- the details, once --}}
<x-panel.card :title="__('Basic Information')" icon="fa fa-info-circle">
    <x-panel.detail-list :items="array_values(array_filter([
        [__('Name'), $title, 'text'],
        [__('Category'), $categoryName],
        [__('Price'), number_format((int) ($gift->price ?? 0)), 'number'],
        [__('Status'), $gift->enable ? [__('Enabled'), 'success'] : [__('Disabled'), 'danger'], 'badge'],
        [__('Music Gift'), (bool) $gift->music_gift, 'bool'],
        $gift->vip_level ? [__('VIP Level'), $vip ? [__('Level') . ' ' . $gift->vip_level, 'warning'] : (string) $gift->vip_level, $vip ? 'badge' : 'text'] : null,
        [__('Created At'), $gift->created_at ? \Carbon\Carbon::parse($gift->created_at)->format('Y-m-d H:i:s') : null, 'number'],
    ]))" />
</x-panel.card>

{{-- The head of a profile (docs/PANEL-UI-KIT.md, design: the panel kit, profile-header/SPEC.md): cover (covers = a list of pictures drawn as x-panel.cover-carousel; cover = one picture), avatar over the cover's edge, name, the identity card under it (number = the ID, identity = [[label, value]] the add-ons give; x-panel.user-identity),
     a meta line, badges, the actions and an optional stat strip. variant user (round avatar, xl) | square (rounded square, lg; a 72px band when
     there is no cover). meta = [[icon, text], ...] or ['icon' => .., 'text' => .., 'ltr' => true] (an id, a number); badges = [[text, tone], ...];
     stats = [[label, value], ...] (4 at most, 2x2 on a phone). verified draws the check after the name. Slots: actions (one primary button at most;
     destructive ones go in a menu), badge-items (extra badges of a feature), meta-items (extra meta items). Every text is escaped. --}}
@props(['variant' => 'user', 'cover' => null, 'covers' => [], 'avatar' => null, 'title' => '', 'verified' => false, 'meta' => [], 'badges' => [], 'stats' => [], 'number' => null, 'identity' => []])
@php
    $variant = $variant === 'square' ? 'square' : 'user';
    $stats = array_slice(array_values($stats), 0, 4);
@endphp
<section {{ $attributes->class(['pnl-profile', 'pnl-profile--' . $variant => $variant !== 'user']) }}>
    @php $coverImages = array_values(array_filter(array_merge((array) $covers, $cover ? [$cover] : []))); @endphp
    @if ($coverImages)
        <div class="pnl-profile__cover"><x-panel.cover-carousel :images="$coverImages" :alt="$title" /></div>
    @else
        <div @class(['pnl-profile__cover', 'is-none' => $variant !== 'user'])></div>
    @endif
    <div class="pnl-profile__main">
        <div class="pnl-profile__avatar"><x-panel.avatar :src="$avatar" :name="$title" :size="$variant === 'user' ? 'xl' : 'lg'" /></div>
        <div class="pnl-profile__id">
            <h2 class="pnl-profile__name"><bdi>{{ $title }}</bdi>@if ($verified)<i class="fa fa-check-circle pnl-profile__verified" role="img" aria-label="{{ __('Verified') }}"></i>@endif</h2>
            <x-panel.user-identity class="pnl-profile__ids" :id="$number" :extra="$identity" />
            @if ($meta || isset($metaItems))
                <div class="pnl-profile__meta">
                    @foreach ($meta as $item)
                        @php [$icon, $text, $ltr] = array_is_list($item) ? $item + [null, null, false] : [$item['icon'] ?? null, $item['text'] ?? null, $item['ltr'] ?? false]; @endphp
                        @continue ($text === null || $text === '')
                        <span>@if ($icon)<i class="{{ $icon }}" aria-hidden="true"></i>@endif @if ($ltr)<bdi dir="ltr" class="pnl-num">{{ $text }}</bdi>@else{{ $text }}@endif</span>
                    @endforeach
                    @isset($metaItems){{ $metaItems }}@endisset
                </div>
            @endif
            @if ($badges || isset($badgeItems))
                <div class="pnl-profile__badges">
                    @foreach ($badges as $badge)
                        @php [$text, $tone] = (array) $badge + [null, 'neutral']; @endphp
                        <x-panel.badge :tone="$tone">{{ $text }}</x-panel.badge>
                    @endforeach
                    @isset($badgeItems){{ $badgeItems }}@endisset
                </div>
            @endif
        </div>
        @isset($actions)
            <div class="pnl-profile__actions">{{ $actions }}</div>
        @endisset
    </div>
    @if ($stats)
        <div class="pnl-profile__stats">
            @foreach ($stats as $stat)
                @php [$label, $value] = array_is_list($stat) ? $stat + [null, null] : [$stat['label'] ?? null, $stat['value'] ?? null]; @endphp
                <div class="pnl-profile__stat"><b><bdi dir="ltr">{{ $value === null || $value === '' ? '—' : $value }}</bdi></b><span>{{ $label }}</span></div>
            @endforeach
        </div>
    @endif
</section>

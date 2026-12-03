{{-- User Statistics, on the kit: look a user up to see his figures, or - with no
     user chosen - the users' own statistics, the SAME section the dashboard's Overview draws (admin.dashboard.sections.users), not a copy of it. --}}
@php
    $isRtl = \App\Models\Language::isRtl(app()->getLocale());
    $defaultImage = asset('images/brand-placeholder.svg');
    $fmt = fn ($v) => is_numeric($v) ? number_format((float) $v) : $v;
    $avatarOf = function ($u) use ($defaultImage) {
        $avatar = \App\Support\Avatar::of($u);
        $url = $avatar ? getImagePath($avatar) : $defaultImage;

        return isImageExists($url) ? $url : $defaultImage;
    };
@endphp

<div class="pnl-userstats" @if($isRtl) dir="rtl" @endif>
    <x-panel.card class="pnl-userstats__search" :title="__('Search for a user')" icon="fa fa-search">
        <div class="pnl-toolbar pnl-toolbar--bare">
            <x-panel.find id="ustat-find" :action="request()->url()" search="q" :value="$query" :placeholder="__('Enter ID or name')" />
            <x-panel.button variant="primary" type="submit" form="ustat-find">{{ __('Search') }}</x-panel.button>
        </div>
        <p class="pnl-hint">{{ __('Search by exact ID or part of the name.') }}</p>

        @if($matches->isNotEmpty())
            <ul class="pnl-list pnl-userstats__matches">
                @foreach($matches as $m)
                    <li><x-panel.user-cell :user="$m" :href="'?user=' . urlencode($m->uid)" /></li>
                @endforeach
            </ul>
        @elseif($query !== '' && ! $user)
            <x-panel.alert tone="warning">{{ __('No users found.') }}</x-panel.alert>
        @endif
    </x-panel.card>

    @if(! $user)
        {{-- its endpoints answer the dashboard's permission, so a staff member without it sees the lookup alone --}}
        @if(\Encore\Admin\Facades\Admin::user()?->can('browse-dashboard'))
            @include('admin.dashboard.sections.users', ['statsBase' => 'admin'])
        @endif
    @else
        <x-panel.profile-header
            :avatar="$avatarOf($user)"
            :title="$user->name"
            :meta="array_values(array_filter([
                ['fa fa-hashtag', $user->uid, true],
                ...array_map(fn ($line) => [$line['icon'], $line['value'], true], array_filter(\App\Admin\Support\UserPeerCells::lines($user), fn ($line) => $line['value'] !== '')),
                ...\App\Admin\Support\ProfileFacts::meta($user, 'statistics'),
            ]))"
        />

        <x-panel.stat-grid dense>
            @foreach($stats['cards'] as $card)
                <x-panel.stat-card :label="$card['label']" :value="$fmt($card['value'])" :tone="$card['tone']" :icon="'fa ' . $card['icon']" :hint="$card['sub'] ?? null" />
            @endforeach
        </x-panel.stat-grid>

        @if($stats['sections'] !== [])
            <div class="pnl-grid pnl-grid--even">
                @foreach($stats['sections'] as $table)
                    <x-panel.card flush :title="$table['title']" :icon="$table['icon']">
                        <table class="pnl-table">
                            <tbody>
                                @foreach($table['rows'] as $label => $value)
                                    <tr><td>{{ $label }}</td><td class="num"><bdi dir="ltr">{{ $fmt($value) }}</bdi></td></tr>
                                @endforeach
                                <tr class="pnl-table__total"><th scope="row">{{ $table['total_label'] }}</th><td class="num"><bdi dir="ltr">{{ $fmt($table['total']) }}</bdi></td></tr>
                            </tbody>
                        </table>
                    </x-panel.card>
                @endforeach
            </div>
        @endif
    @endif
</div>

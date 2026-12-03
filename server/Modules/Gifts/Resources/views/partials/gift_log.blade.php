{{-- The gifts tab of a user's profile (the kit), one markup for the admin profile and the three position portals.
     In: $user, $giftType (receiver|sender), $giftSLogs (paginator|list), $diamonds, $totalGiftCoins (sender figure, optional),
         $formAction, $resetUrl, $pjax (bool), $agencyFilter (bool: the host-agency select of the receiver side, with its search script),
         $filterAgencyId / $filterAgencyName (the select's current option), $links = ['user' => fn(id), 'gift' => fn(gift)|null, 'agency' => fn(id)],
         $richGift (bool: the gift cell carries its id, category and PK flag) --}}
@php
    $links = $links ?? [];
    $richGift = $richGift ?? false;
    $pjax = $pjax ?? false;
    $agencyFilter = $agencyFilter ?? false;
    $paged = $giftSLogs instanceof \Illuminate\Pagination\LengthAwarePaginator;
    $nobody = asset('images/businessman-icon.jpg');
    $context = $context ?? ($pjax ? 'portal' : 'admin');
    $portalPrefix = $portalPrefix ?? '';
    $e = fn ($v) => e((string) $v);
    $cell = function (?string $href, string $img, string $name, string $sub, bool $wide = false) use ($e) {
        $inner = '<img class="pnl-ucell__av' . ($wide ? ' pnl-ucell__av--wide' : '') . '" src="' . $e($img) . '" alt="" loading="lazy"><span><bdi class="pnl-ucell__name">' . $e($name) . '</bdi><span class="pnl-ucell__ids"><span>' . $e($sub) . '</span></span></span>';

        return new \Illuminate\Support\HtmlString($href ? '<a class="pnl-ucell" target="_blank" href="' . $e($href) . '">' . $inner . '</a>' : '<div class="pnl-ucell">' . $inner . '</div>');
    };
    $categoryName = function ($gift) {
        if (! $gift) {
            return '';
        }
        if (! $gift->relationLoaded('category')) {
            $gift->load('category');
        }
        $title = $gift->category?->title;
        if (! $title) {
            return '';
        }

        return is_array($title) ? trim($title[app()->getLocale()] ?? $title['en'] ?? '') : trim($title);
    };

    $rows = collect($paged ? $giftSLogs->items() : ($giftSLogs ?? []))->map(function ($log) use ($giftType, $links, $richGift, $cell, $e, $nobody, $categoryName, $context, $portalPrefix) {
        $other = $giftType === 'receiver' ? $log->sender : $log->receiver;
        $personImg = getImagePath(\App\Support\Avatar::of($other)) ?: $nobody;
        if (! isImageExists($personImg)) {
            $personImg = $nobody;
        }
        $who = ($giftType === 'receiver' && (int) ($log->giftId ?? 0) === 0)
            ? new \Illuminate\Support\HtmlString('<strong>' . $e(__('remaining diamond')) . '</strong>')
            : $cell(isset($links['user']) ? $links['user'](@$other->id ?? 0) : null, $personImg, (string) (@$other->name ?? ''), 'UID: ' . (@$other->uid ?? ''));

        $placeCells = [];
        foreach (\Modules\Gifts\Support\GiftLogColumns::all() as $placeKey => $placeColumn) {
            $placeCells[$placeKey] = ($placeColumn['cell'])($log, $cell, $context, $portalPrefix) ?? '';
        }

        $moment = $log->moment;
        $galleries = @$moment->images;
        $momentCell = __('No Image');
        if ($galleries && $galleries->count() > 0) {
            $gid = 'image-gallery-' . (int) $moment->id;
            $imgs = '';
            foreach ($galleries as $g) {
                $u = getDriverUrl() . '/' . $g->image;
                $imgs .= '<img src="' . $e($u) . '" data-original="' . $e($u) . '" loading="lazy" class="gallery-image" alt="">';
            }
            $first = getDriverUrl() . '/' . $galleries->first()->image;
            $momentCell = new \Illuminate\Support\HtmlString('<div id="' . $gid . '" hidden>' . $imgs . '</div><img class="pnl-img pnl-img--zoom pnl-img--thumb" src="' . $e($first) . '" alt="" onclick="document.querySelector(\'#' . $gid . ' img\').click()"><script>new Viewer(document.getElementById(\'' . $gid . '\'));</script>');
        }

        $gift = $log->gift;
        $giftName = $gift ? (\App\Support\LocalizedText::of($gift, 'name') ?? '') : '';
        $giftImg = handleShowImageWithTypes($gift->id ?? 0, getImagePath($gift->img ?? ''), 30, 30);
        $giftSub = $richGift
            ? $e(__('Gift ID')) . ': ' . $e($gift->id ?? 0) . '<br>' . $e(__('Type')) . ': ' . $e($categoryName($gift) ?: '-') . (@$gift->pk ? '<br>' . $e(__('PK')) : '')
            : '';
        $giftHref = isset($links['gift']) && $links['gift'] ? $links['gift']($gift) : null;
        $giftInner = $giftImg . '<span><bdi class="pnl-ucell__name">' . $e($giftName) . '</bdi>' . ($giftSub !== '' ? '<span class="pnl-ucell__ids"><span>' . $giftSub . '</span></span>' : '') . '</span>';
        $giftCell = new \Illuminate\Support\HtmlString($giftHref ? '<a class="pnl-ucell" target="_blank" href="' . $e($giftHref) . '">' . $giftInner . '</a>' : '<div class="pnl-ucell">' . $giftInner . '</div>');

        $agencyCell = '';
        if ($giftType === 'receiver') {
            if ($log->agency_id) {
                $agency = $log->agency;
                $agencyImg = getImagePath(@$agency->img) ?: asset('images/icon-agency.jpg');
                if (! isImageExists($agencyImg)) {
                    $agencyImg = asset('images/icon-agency.jpg');
                }
                $agencyCell = $cell(isset($links['agency']) ? $links['agency']($agency->id ?? 0) : null, $agencyImg, (string) ($agency->name ?? ''), 'id: ' . ($agency->id ?? 0), true);
            } else {
                $agencyCell = new \Illuminate\Support\HtmlString('<span class="pnl-t-danger">' . $e(__('not join to agency')) . '</span>');
            }
        }

        return [
            'id' => $log->id ?? 0,
            'who' => $who,
            ...$placeCells,
            'moment' => $momentCell,
            'gift' => $giftCell,
            'agency' => $agencyCell,
            'qty' => new \Illuminate\Support\HtmlString(\Illuminate\Support\Facades\Blade::render('<x-panel.badge tone="info"><i class="fas fa-times"></i> {{ $n }}</x-panel.badge>', ['n' => $log->giftNum])),
            'price' => new \Illuminate\Support\HtmlString(\Illuminate\Support\Facades\Blade::render('<x-panel.badge tone="warning"><i class="fas fa-coins"></i> {{ $n }}</x-panel.badge>', ['n' => number_format($log->giftPrice)])),
            'at' => \Carbon\Carbon::parse($log->created_at)->format('Y-m-d H:i'),
        ];
    })->all();

    $placeLabels = array_map(fn (array $c) => ($c['label'])(), \Modules\Gifts\Support\GiftLogColumns::all());
    $columns = ['id' => ['label' => '#', 'num' => true], 'who' => $giftType === 'receiver' ? __('Sender') : __('Receiver'), ...$placeLabels, 'moment' => __('moment'), 'gift' => __('gift')]
        + ($giftType === 'receiver' ? ['agency' => __('agency')] : [])
        + ['qty' => __('quantity'), 'price' => __('price'), 'at' => __('Created at')];
@endphp

<x-panel.card :title="__('gift Reports')" icon="fas fa-gift">
    @if ($paged)
        <x-slot:actions><x-panel.badge tone="accent">{{ $giftSLogs->total() }} {{ __('total') }}</x-panel.badge></x-slot:actions>
    @endif

    <x-panel.tabs :label="__('gift Reports')" variant="pill">
        <x-panel.tab href="?tab=gift-log&gift_type=receiver" icon="fas fa-download" :active="$giftType == 'receiver'">{{ __('received gift') }}</x-panel.tab>
        <x-panel.tab href="?tab=gift-log&gift_type=sender" icon="fas fa-upload" :active="$giftType == 'sender'">{{ __('sent gift') }}</x-panel.tab>
    </x-panel.tabs>

    <form action="{{ $formAction }}" class="gift-log-form" method="GET" @if ($pjax) pjax-container @endif>
        <input type="hidden" name="tab" value="gift-log">
        <input type="hidden" name="gift_type" value="{{ $giftType }}">
        <input type="hidden" name="gift_page" value="{{ request()->get('gift_page', 1) }}">
        <x-panel.toolbar>
            <x-panel.field :label="__('From Date')" for="from_date"><input type="date" class="pnl-input" id="from_date" name="start_at" value="{{ request('start_at') }}"></x-panel.field>
            <x-panel.field :label="__('To Date')" for="to_date"><input type="date" class="pnl-input" id="to_date" name="end_at" value="{{ request('end_at') }}"></x-panel.field>
            @if ($giftType == 'receiver')
                <x-panel.field :label="__('Agency')" for="agency_id">
                    @if ($agencyFilter)
                        {{-- a search over the host agencies --}}
                        <x-panel.remote-select id="agency_id" name="agency_id" url="/api/search/host-agency" :placeholder="__('Select agency')" :selected="! empty($filterAgencyId) ? [$filterAgencyId, (! empty($filterAgencyName) ? $filterAgencyName . ' - ' : '') . $filterAgencyId] : null" />
                    @else
                        <div class="pnl-selectwrap">
                            <select class="pnl-select" id="agency_id" name="agency_id">
                                @if (! empty($filterAgencyId))
                                    <option value="{{ $filterAgencyId }}" selected>{{ (! empty($filterAgencyName) ? $filterAgencyName . ' - ' : '') . $filterAgencyId }}</option>
                                @endif
                            </select>
                        </div>
                    @endif
                </x-panel.field>
            @endif
            <x-slot:end>
                <x-panel.button type="submit" variant="primary" size="sm" icon="fa fa-search">{{ __('Search') }}</x-panel.button>
                <x-panel.button :href="$resetUrl" size="sm" icon="fa fa-undo">{{ __('Reset') }}</x-panel.button>
            </x-slot:end>
        </x-panel.toolbar>
    </form>

    {{-- The money totals of the account are the admin's: a position portal shows nobody's money but its owner's (owner, 11-12). --}}
    @if ($context === 'admin')
        <x-panel.stat-grid size="sm">
            <x-panel.stat-card :label="$giftType == 'receiver' ? __('total diamonds received') : __('total diamonds sent')" :value="number_format(@$diamonds)" :image="asset('images/diamond.jpg')" />
            @if ($giftType == 'sender' && isset($totalGiftCoins))
                <x-panel.stat-card :label="__('total_diamonds_sent')" :value="number_format(@$totalGiftCoins ?? 0)" :image="asset('images/diamond.jpg')" tone="success" />
            @endif
        </x-panel.stat-grid>
    @endif
</x-panel.card>

<x-panel.data-table :columns="$columns" :rows="$rows" empty-icon="fas fa-gift" :empty-title="__('No data available')">
    @if ($paged)
        <x-slot:foot>
            <x-panel.pagination :paginator="$giftSLogs->appends([
                'tab' => 'gift-log',
                'gift_type' => $giftType,
                'start_at' => request('start_at'),
                'end_at' => request('end_at'),
                'gift_page' => $giftSLogs->currentPage(),
            ])" />
        </x-slot:foot>
    @endif
</x-panel.data-table>

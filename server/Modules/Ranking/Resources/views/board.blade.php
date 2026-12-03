{{-- Ranking > Ranking board: the boards of the app, read-only. The rows are the API's (RankingService::panelBoard); a link of a tab keeps the other two choices. --}}
@php
    $isAgency = $class === 5;
    $url = fn (array $with) => url(config('admin.route.prefix') . '/ranking-board') . '?' . http_build_query(array_merge(['class' => $class, 'type' => $type, 'limit' => $limit], $with));
    $medalImg = fn ($m) => getImagePath((string) ($m['image'] ?? ''));
@endphp
<div id="rankingBoard">
    <p class="pnl-hint">{{ __('ranking::board.note') }}</p>

    <x-panel.tabs :label="__('ranking::board.board')" wrap>
        @foreach ($boards as $c => $label)
            <x-panel.tab :href="$url(['class' => $c])" :active="$c === $class">{{ __('ranking::board.' . $label) }}</x-panel.tab>
        @endforeach
    </x-panel.tabs>
    <x-panel.tabs :label="__('ranking::board.period')" variant="pill">
        @foreach ($periods as $t => $label)
            <x-panel.tab :href="$url(['type' => $t])" :active="$t === $type">{{ __('ranking::board.' . $label) }}</x-panel.tab>
        @endforeach
    </x-panel.tabs>
    <x-panel.tabs :label="__('ranking::board.rows')" variant="pill">
        @foreach ($limits as $l)
            <x-panel.tab :href="$url(['limit' => $l])" :active="$l === $limit">{{ $l }}</x-panel.tab>
        @endforeach
    </x-panel.tabs>

    @if (count($rows) === 0)
        <x-panel.empty>{{ __('ranking::board.empty') }}</x-panel.empty>
    @else
        <x-panel.table :title="__('ranking::board.' . $boards[$class]) . ' - ' . __('ranking::board.' . $periods[$type])" mobile="stack">
            <table class="pnl-table" data-ranking-rows="{{ count($rows) }}">
                <thead>
                    <tr>
                        <th>{{ __('ranking::board.rank') }}</th>
                        <th>{{ $isAgency ? __('ranking::board.agency') : __('ranking::board.user') }}</th>
                        <th>{{ __('ranking::board.id') }}</th>
                        @unless ($isAgency)
                            <th>{{ __('ranking::board.levels') }}</th>
                            <th>{{ __('ranking::board.medals') }}</th>
                        @endunless
                        <th>{{ __('ranking::board.total') }}</th>
                        <th>{{ __('ranking::board.gap') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $row)
                        <tr data-rank="{{ $row['rank'] }}">
                            <td data-label="{{ __('ranking::board.rank') }}"><x-panel.badge :tone="$row['rank'] <= 3 ? 'accent' : 'neutral'">{{ $row['rank'] }}</x-panel.badge></td>
                            <td data-label="{{ $isAgency ? __('ranking::board.agency') : __('ranking::board.user') }}">
                                <span class="pnl-ucell">
                                    <x-panel.avatar :src="getImagePath((string) ($row['avatar'] ?? ''))" :name="$row['name'] ?? ''" />
                                    <bdi class="pnl-ucell__name">{{ $row['name'] ?? '' }}</bdi>
                                </span>
                            </td>
                            <td data-label="{{ __('ranking::board.id') }}"><bdi dir="ltr" data-public-id>{{ $row['public_id'] ?? '' }}</bdi></td>
                            @unless ($isAgency)
                                <td data-label="{{ __('ranking::board.levels') }}">
                                    <span title="{{ __('ranking::board.sender_level') }}">{{ __('ranking::board.sender_level') }}: <bdi dir="ltr">{{ $row['sender_level'] ?? 0 }}</bdi></span><br>
                                    <span title="{{ __('ranking::board.receiver_level') }}">{{ __('ranking::board.receiver_level') }}: <bdi dir="ltr">{{ $row['receiver_level'] ?? 0 }}</bdi></span>
                                    @if (! empty($row['vip_level']))
                                        <br><x-panel.badge tone="warning">{{ __('ranking::board.vip') }} <bdi dir="ltr">{{ $row['vip_level'] }}</bdi></x-panel.badge>
                                    @endif
                                </td>
                                <td data-label="{{ __('ranking::board.medals') }}">
                                    @foreach (array_slice($row['achievement_images'] ?? [], 0, 3) as $medal)
                                        @if ($medalImg($medal) !== '')
                                            <img src="{{ $medalImg($medal) }}" alt="{{ $medal['title'] ?? '' }}" title="{{ $medal['title'] ?? '' }}" width="28" height="28" loading="lazy">
                                        @endif
                                    @endforeach
                                </td>
                            @endunless
                            <td data-label="{{ __('ranking::board.total') }}"><bdi dir="ltr" data-score="{{ $row['score'] ?? '' }}">{{ number_format((int) ($row['score'] ?? 0)) }}</bdi> <span class="pnl-hint"><bdi dir="ltr">({{ $row['score_text'] ?? '' }})</bdi></span></td>
                            <td data-label="{{ __('ranking::board.gap') }}"><bdi dir="ltr">{{ $row['gap_to_above'] === null || ! isset($row['gap_to_above']) ? '-' : number_format((int) $row['gap_to_above']) }}</bdi></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </x-panel.table>
    @endif
</div>

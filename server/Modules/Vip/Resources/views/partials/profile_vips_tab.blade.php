{{-- The "vips" tab of the portal user profiles (country / region / BD), on the panel kit: x-panel.table, x-panel.empty. $userVips: paginator of UserVip. --}}
@php
    $columns = [__('level'), __('expire'), __('qty'), __('total Price')];
@endphp
<x-panel.table :title="__('vips')">
    @if ($userVips && $userVips->count())
        <table class="pnl-table" id="vip">
            <thead>
                <tr>
                    <th>#</th>
                    @foreach ($columns as $column)
                        <th>{{ $column }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($userVips as $index => $userVip)
                    <tr>
                        <td data-label="#"><span class="pnl-num">{{ $index + 1 + (($userVips->currentPage() - 1) * $userVips->perPage()) }}</span></td>
                        <td data-label="{{ $columns[0] }}"><span class="pnl-num">{{ $userVip->level }}</span></td>
                        <td data-label="{{ $columns[1] }}">{{ (!empty($userVip->expire) && $userVip->expire != '0') ? \Carbon\Carbon::parse($userVip->expire)->format('Y-m-d H:i:s') : __('Forever') }}</td>
                        <td data-label="{{ $columns[2] }}"><span class="pnl-num">{{ @$userVip->qty ?? 0 }}</span></td>
                        <td data-label="{{ $columns[3] }}"><span class="pnl-num">{{ @$userVip->total ?? 0 }}</span></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        <x-slot:foot>
            {{ $userVips->appends(['tab' => 'vips', 'vip_page' => $userVips->currentPage()])->links('vendor.pagination.default') }}
        </x-slot:foot>
    @else
        <x-panel.empty icon="fa fa-crown" :title="__('No VIP records found')" />
    @endif
</x-panel.table>

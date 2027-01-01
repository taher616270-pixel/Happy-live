{{-- The "vips" tab of the admin user page, on the panel kit: x-panel.table, x-panel.badge, x-panel.empty. $userVips: paginator of UserVip. --}}
@php
    $columns = [__('level'), __('expire'), __('qty'), __('total Price'), __('receive_type'), ''];
@endphp
<x-panel.table :title="__('vips')">
    @if ($userVips && $userVips->count())
        <x-slot:actions>
            <x-panel.badge tone="accent">{{ $userVips->total() }} {{ __('total') }}</x-panel.badge>
        </x-slot:actions>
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
                    @php
                        $hasExpire = ! empty($userVip->expire) && $userVip->expire != '0';
                        $expireDisplay = $hasExpire ? \Carbon\Carbon::parse($userVip->expire)->format('Y-m-d H:i:s') : $userVip->days;
                        $isExpired = $hasExpire && \Carbon\Carbon::parse($userVip->expire)->isPast();
                        $receiveType = (string) (@$userVip->receive_type ?? '');
                        $receiveTone = ['send-vip' => 'info', 'admin-dedicate' => 'success', 'purchase' => 'warning'][$receiveType] ?? 'neutral';
                    @endphp
                    <tr>
                        <td data-label="#"><span class="pnl-num">{{ $index + 1 + (($userVips->currentPage() - 1) * $userVips->perPage()) }}</span></td>
                        <td data-label="{{ $columns[0] }}"><x-panel.badge tone="warning"><i class="fa fa-crown" aria-hidden="true"></i><span class="pnl-num">{{ $userVip->level }}</span></x-panel.badge></td>
                        <td data-label="{{ $columns[1] }}"><x-panel.badge :tone="$isExpired ? 'danger' : 'success'"><i class="fa {{ $isExpired ? 'fa-times-circle' : 'fa-check-circle' }}" aria-hidden="true"></i><span>{{ $expireDisplay }}</span></x-panel.badge></td>
                        <td data-label="{{ $columns[2] }}"><span class="pnl-num">{{ @$userVip->qty ?? 0 }}</span></td>
                        <td data-label="{{ $columns[3] }}"><span class="pnl-num">{{ @$userVip->total ?? 0 }}</span></td>
                        <td data-label="{{ $columns[4] }}">
                            <x-panel.badge :tone="$receiveTone">{{ $receiveType }}</x-panel.badge>
                            @if ($receiveType === 'send-vip' && @$userVip->sender)
                                <a class="pnl-hint" href="{{ url('admin/users/' . $userVip->sender->id) }}">sender: {{ $userVip->sender->name ?? 'Unknown User' }}</a>
                            @endif
                            @if ($receiveType === 'admin-dedicate' && @$userVip->admin)
                                <a class="pnl-hint" href="{{ url('admin/auth/users/' . $userVip->admin->id) }}">admin: {{ $userVip->admin->name ?? 'Unknown Admin' }}</a>
                            @endif
                        </td>
                        <td data-label="{{ __('vip::dashboard.delete') }}">
                            <form method="POST" action="{{ url('admin/delete-user-vip/' . $userVip->id) }}" data-confirm="{{ __('vip::dashboard.delete') }}?" data-confirm-tone="danger">
                                @csrf
                                <x-panel.button type="submit" variant="ghost" size="sm" icon="fa fa-trash" class="pnl-btn--danger-text delete-vip-btn" data-id="{{ $userVip->id }}">{{ __('vip::dashboard.delete') }}</x-panel.button>
                            </form>
                        </td>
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

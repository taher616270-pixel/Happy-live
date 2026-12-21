@extends('panel.document')

@section('title', __('Duplicate Orders Report - Coin Game Archive'))
@section('doc_width', '1400px')

@php
    $net = (int) $summary->total_coins_added - (int) $summary->total_coins_deducted;
    $signed = fn ($n) => ($n >= 0 ? '+' : '') . number_format($n);
@endphp

@section('content')
    <x-panel.card :title="__('Duplicate Orders Report')" :subtitle="__('Coin Game Archive - Duplicate Records Analysis')" icon="fa fa-files-o">
        <x-panel.stat-grid>
            <x-panel.stat-card :label="__('Total Duplicate Orders')" :value="$summary->total_duplicate_orders" icon="fa fa-clone" />
            <x-panel.stat-card :label="__('Total Affected Records')" :value="$summary->total_records_affected" icon="fa fa-database" tone="info" />
            <x-panel.stat-card :label="__('Total Coins Deducted')" :value="number_format($summary->total_coins_deducted)" icon="fa fa-minus-circle" tone="danger" />
            <x-panel.stat-card :label="__('Total Coins Added')" :value="number_format($summary->total_coins_added)" icon="fa fa-plus-circle" tone="success" />
            <x-panel.stat-card :label="__('Net Change')" :value="$signed($net)" icon="fa fa-exchange" :tone="$net >= 0 ? 'success' : 'danger'" />
            <x-panel.stat-card :label="__('Affected Users Count')" :value="$summary->affected_users_count" icon="fa fa-users" tone="warning" />
        </x-panel.stat-grid>
    </x-panel.card>

    @if($records->count() > 0)
        <x-panel.table :title="__('Duplicate Order Details')" mobile="scroll">
            <table class="pnl-table">
                <thead>
                    <tr>
                        <th scope="col">{{ __('Order ID') }}</th>
                        <th scope="col">{{ __('User') }}</th>
                        <th scope="col" class="is-num">{{ __('Records Count') }}</th>
                        <th scope="col" class="is-num">{{ __('coin_archive_report_coins_deducted') }}</th>
                        <th scope="col" class="is-num">{{ __('coin_archive_report_coins_added') }}</th>
                        <th scope="col" class="is-num">{{ __('Net Change') }}</th>
                        <th scope="col" class="is-num">{{ __('Current Balance') }}</th>
                        <th scope="col" class="is-num">{{ __('Expected Balance') }}</th>
                        <th scope="col">{{ __('Status') }}</th>
                        <th scope="col">{{ __('Date') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($records as $record)
                        <tr>
                            <td><bdi dir="ltr" class="pnl-num">{{ $record['order_id'] }}</bdi></td>
                            <td>
                                <span class="pnl-ucell__name">{{ $record['user_name'] }}</span>
                                <span class="pnl-ucell__ids">#{{ $record['user_id'] }}</span>
                            </td>
                            <td class="is-num"><bdi dir="ltr">{{ $record['record_count'] }}</bdi></td>
                            <td class="is-num"><bdi dir="ltr" class="pnl-num is-neg">{{ $record['total_deduct'] > 0 ? '-' . number_format($record['total_deduct']) : '-' }}</bdi></td>
                            <td class="is-num"><bdi dir="ltr" class="pnl-num is-pos">{{ $record['total_add'] > 0 ? '+' . number_format($record['total_add']) : '-' }}</bdi></td>
                            <td class="is-num"><bdi dir="ltr" class="pnl-num {{ $record['net_change'] >= 0 ? 'is-pos' : 'is-neg' }}">{{ $signed($record['net_change']) }}</bdi></td>
                            <td class="is-num"><bdi dir="ltr">{{ number_format($record['current_coin_balance']) }}</bdi></td>
                            <td class="is-num"><bdi dir="ltr">{{ number_format($record['expected_coin_balance_after_changes']) }}</bdi></td>
                            <td>
                                @if($record['total_deduct'] > 0 && $record['total_add'] > 0)
                                    <x-panel.badge tone="warning">{{ __('Deduction + Addition') }}</x-panel.badge>
                                @elseif($record['total_deduct'] > 0)
                                    <x-panel.badge tone="danger">{{ __('Deduction') }}</x-panel.badge>
                                @else
                                    <x-panel.badge tone="success">{{ __('Addition') }}</x-panel.badge>
                                @endif
                            </td>
                            <td><bdi dir="ltr" class="pnl-ucell__ids">{{ \Carbon\Carbon::parse($record['first_created_at'])->format('Y-m-d H:i') }}</bdi></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </x-panel.table>
        <x-panel.pagination :paginator="$records" />
    @else
        <x-panel.card :title="__('Duplicate Order Details')">
            <x-panel.empty icon="fa fa-check-circle" :title="__('No duplicate orders')">{{ __('All orders are unique; there are no duplicates') }}</x-panel.empty>
        </x-panel.card>
    @endif

    <p class="pnl-doc__note">{{ __('Report generated at:') }} <bdi dir="ltr">{{ $timestamp->format('Y-m-d H:i:s') }}</bdi></p>
    <p class="pnl-doc__note">{{ __('This report lists every order that has more than one record in the coin game archive table') }}</p>
@endsection

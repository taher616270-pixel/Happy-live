@props(['ban'])
@php
    $status = \App\Support\BanView::status($ban);
    $tone = ['active' => 'danger', 'lifted' => 'success', 'expired' => 'neutral', 'legacy' => 'neutral'][$status];
    $label = ['active' => __('Active'), 'lifted' => __('Lifted'), 'expired' => __('Expired'), 'legacy' => __('Legacy')][$status];
@endphp
<x-panel.badge :tone="$tone">{{ $label }}</x-panel.badge>
@if ($status === 'lifted')
    <div class="pnl-chip-sub">
        <bdi>{{ $ban->liftedByAdmin?->name }}</bdi> <span dir="ltr">{{ $ban->lifted_at->format('Y-m-d H:i') }}</span>
        @if ((string) $ban->lifted_reason !== '')
            <div>{{ $ban->lifted_reason }}</div>
        @endif
    </div>
@endif

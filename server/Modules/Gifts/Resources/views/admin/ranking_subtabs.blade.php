{{-- The two strips of the monthly ranking tab of the gift summary: receiver | sender, and highest | lowest first (kit pill tabs). --}}
<div class="pnl-actions">
    <x-panel.tabs variant="pill">
        <x-panel.tab :href="$receiverUrl" :active="$subTab === 'receiver'" data-pjax><i class="fas fa-download" aria-hidden="true"></i> {{ __('Receiver') }}</x-panel.tab>
        <x-panel.tab :href="$senderUrl" :active="$subTab === 'sender'" data-pjax><i class="fas fa-upload" aria-hidden="true"></i> {{ __('Sender') }}</x-panel.tab>
    </x-panel.tabs>
    <x-panel.tabs variant="pill">
        <x-panel.tab :href="$descUrl" :active="$sortDir === 'desc'" data-pjax><i class="fas fa-sort-amount-down" aria-hidden="true"></i> {{ __('Highest First') }}</x-panel.tab>
        <x-panel.tab :href="$ascUrl" :active="$sortDir === 'asc'" data-pjax><i class="fas fa-sort-amount-up" aria-hidden="true"></i> {{ __('Lowest First') }}</x-panel.tab>
    </x-panel.tabs>
</div>

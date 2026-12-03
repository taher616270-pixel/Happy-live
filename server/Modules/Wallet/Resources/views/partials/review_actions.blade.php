{{-- approve / reject of one pending withdrawal, from its page. $id. Each button opens a kit drawer that asks, and its button posts to the same route as the queue's row action. --}}
<div class="pnl-actions">
    <x-panel.button variant="primary" size="sm" type="button" data-drawer="wd-approve-{{ $id }}"><i class="fa fa-check"></i>{{ __('Approved') }}</x-panel.button>
    <x-panel.button variant="danger" size="sm" type="button" data-drawer="wd-reject-{{ $id }}"><i class="fa fa-times"></i>{{ __('Reject') }}</x-panel.button>
</div>

<x-panel.drawer id="wd-approve-{{ $id }}" :title="__('Approved')" size="sm">
    <p>{{ __('Are you sure you want to approve this withdrawal?') }}</p>
    <form id="wd-approve-form-{{ $id }}" method="post" action="{{ route('admin.withdrawals.approve', $id) }}">
        @csrf
        <input type="hidden" name="_from" value="detail">
    </form>
    <x-slot:foot>
        <x-panel.button data-drawer-close>{{ __('Cancel') }}</x-panel.button>
        <x-panel.button variant="primary" type="submit" form="wd-approve-form-{{ $id }}" data-busy>{{ __('Approved') }}</x-panel.button>
    </x-slot:foot>
</x-panel.drawer>

<x-panel.drawer id="wd-reject-{{ $id }}" :title="__('Reject')" size="sm">
    <p>{{ __('Do you want to reject this withdrawal request?') }}</p>
    <form id="wd-reject-form-{{ $id }}" method="post" action="{{ route('admin.withdrawals.reject', $id) }}">
        @csrf
        <input type="hidden" name="_from" value="detail">
    </form>
    <x-slot:foot>
        <x-panel.button data-drawer-close>{{ __('Cancel') }}</x-panel.button>
        <x-panel.button variant="danger" type="submit" form="wd-reject-form-{{ $id }}" data-busy>{{ __('Reject') }}</x-panel.button>
    </x-slot:foot>
</x-panel.drawer>

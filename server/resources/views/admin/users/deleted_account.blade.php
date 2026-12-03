{{-- The page of one deleted account (Users > Account Deletion > a row): the account as it was, when and why it was deleted, until when it can be
     restored, the addresses and the device it used, and the Restore button. $user is the soft-deleted row (its own page: /users/{id} has no
     deleted accounts), $request the last deletion request (reason + note the person gave), $until the last day of the restore period. --}}
@php
    $name = trim((string) $user->name) !== '' ? $user->name : ($request?->user_name ?? '');
@endphp
<x-panel.card :title="__('Deleted account')" icon="fa fa-user-times">
    <x-slot:actions>
        @if ($canRestore)
            <form action="{{ admin_url('trashed-users/' . $user->id . '/restore') }}" method="POST">
                @csrf
                <x-panel.button type="submit" variant="primary" icon="fa fa-undo">{{ __('dashboard.returnAccount') }}</x-panel.button>
            </form>
        @endif
        <x-panel.button :href="admin_url('trashed-users')" icon="fa fa-arrow-left">{{ __('Back') }}</x-panel.button>
    </x-slot:actions>

    <div class="pnl-userhead">
        <x-panel.user-cell :user="$user->setAttribute('name', $name)" />
    </div>

    <x-panel.alert :tone="$restorable ? 'warning' : 'danger'">
        @if ($restorable)
            {{ __('This account can be restored until :date.', ['date' => $until->format('Y-m-d')]) }}
        @else
            {{ __('The restore period of this account ended on :date.', ['date' => $until?->format('Y-m-d')]) }}
        @endif
    </x-panel.alert>

    <x-panel.detail-list :columns="2" :items="[
        [__('Id'), $user->uid, 'id'],
        [__('Name'), $name],
        [__('Email'), $user->email],
        [__('Deleted at'), $user->deleted_at?->format('Y-m-d H:i')],
        [__('Can be restored until'), $until?->format('Y-m-d')],
        [__('Reason'), $request?->reason_title],
        [__('Deleted from'), $request?->source],
        [__('Note'), $request?->note, 'long'],
    ]" />
</x-panel.card>

<x-panel.table :title="__('IP addresses')" density="compact">
    @if ($ips->isEmpty())
        <x-panel.empty icon="fa fa-globe">{{ __('No address was recorded for this account.') }}</x-panel.empty>
    @else
        <table>
            <thead><tr><th>{{ __('IP') }}</th><th>{{ __('Seen from') }}</th><th>{{ __('Last seen') }}</th></tr></thead>
            <tbody>
                @foreach ($ips as $ip)
                    <tr>
                        <td data-label="{{ __('IP') }}"><bdi dir="ltr">{{ $ip->ip }}</bdi></td>
                        <td data-label="{{ __('Seen from') }}">{{ (int) $ip->user_type === 1 ? __('Dashboard') : __('App') }}</td>
                        <td data-label="{{ __('Last seen') }}">{{ $ip->updated_at?->format('Y-m-d H:i') }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</x-panel.table>

<x-panel.card :title="__('Device')" icon="fa fa-mobile">
    <x-panel.detail-list :items="[
        [__('Device'), $user->device_token ? '…' . substr((string) $user->device_token, -12) : null, 'id'],
        [__('Other accounts on this device'), $sameDevice, 'number'],
    ]" />
</x-panel.card>

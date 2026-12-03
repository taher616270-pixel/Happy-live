{{-- The row-expand of the free-users grid: the kit's profile header (photo, name, id, email, and the lines features add through UserPeerCells). --}}
@php($peerMeta = collect(\App\Admin\Support\UserPeerCells::lines($user))->map(fn ($line) => ['fa fa-address-card', $line['value'] !== '' ? $line['value'] : '-', true])->all())
<x-panel.profile-header :title="$user->name ?? ''" :avatar="getImagePath(@$user->avatar)"
    :meta="array_merge([['fa fa-id-badge', $user->uid, true], ['fa fa-envelope', $user->email, true]], $peerMeta)" />

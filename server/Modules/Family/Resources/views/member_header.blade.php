@php
    $role = (int) ($user->familyType?->user_type ?? 0);
    $roleLabel = match ($role) { 2 => __('Owner'), 1 => __('family::admin.admin'), default => __('Member') };
    $roleTone = match ($role) { 2 => 'warning', 1 => 'info', default => 'neutral' };
@endphp
<x-panel.card :title="__('user')">
    <x-panel.user-cell :user="$user" :href="admin_url('users/' . $user->id)" />
    <x-panel.detail-list :columns="2" :items="[
        [__('Family'), [$user->family?->name ?? '', url('admin/families/' . ($user->family?->id ?? 0))], 'link'],
        [__('type'), [$roleLabel, $roleTone], 'badge'],
    ]" />
</x-panel.card>

{{-- The Profile tab of Account Settings (kit): the cover a person without cover photos is shown. One form card closed by its save bar; the reset is its own form. --}}
@php($uploaded = \Modules\Profile\Support\DefaultCover::uploaded())
@php($shown = \Modules\Profile\Support\DefaultCover::url())
<form id="profile-default-cover-reset" action="{{ admin_url('profile/profile-settings/reset') }}" method="POST">@csrf</form>
<form action="{{ admin_url('profile/profile-settings') }}" method="POST" enctype="multipart/form-data">
    @csrf
    <x-panel.form-section :title="__('Profile settings')" icon="fa fa-user">
        <x-panel.image-slot :label="__('Default cover photo')" name="default_cover" :is-default="$uploaded === null" reset-form="profile-default-cover-reset" :hint="__('Default cover photo hint')">
            @if ($shown !== '')
                <img src="{{ $shown }}" alt="">
            @endif
        </x-panel.image-slot>
        @error('default_cover')<small class="pnl-hint">{{ $message }}</small>@enderror
    </x-panel.form-section>
    <x-panel.save-bar attached :more="false" />
</form>

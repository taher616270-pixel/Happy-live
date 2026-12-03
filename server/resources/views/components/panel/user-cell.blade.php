@props(['user', 'href' => null, 'uid' => null])
@php $href = \App\Admin\Support\SafeUrl::of($href); @endphp
@php
    $__avatar = getImagePath(\App\Support\Avatar::of($user));
@endphp
@if ($user)
@php $__tag = $href ? 'a' : 'div'; @endphp
<{{ $__tag }} @if ($href) href="{{ $href }}" @endif class="pnl-ucell">
    @if ($__avatar)
        <img class="pnl-ucell__av" src="{{ $__avatar }}" alt="" loading="lazy">
    @else
        <span class="pnl-ucell__av" aria-hidden="true"></span>
    @endif
    <span>
        <bdi class="pnl-ucell__name">{{ $user->name }}</bdi>
        <span class="pnl-ucell__ids"><span><bdi dir="auto">ID: <bdi dir="ltr">{{ $user->uid }}</bdi></bdi></span></span>
    </span>
</{{ $__tag }}>
@else
<span class="text-muted">{{ __('Deleted user') }}@if ($uid) <bdi dir="auto">ID: <bdi dir="ltr">{{ $uid }}</bdi></bdi>@endif</span>
@endif

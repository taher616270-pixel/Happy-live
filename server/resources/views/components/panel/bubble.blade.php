{{-- One message of a conversation (docs/PANEL-UI-KIT.md): side in (the other person, on the start side) | out (us, on the end side, the
     accent tint); author and time under it, an optional picture (opens in a new tab), the text in the slot - escaped by the caller's {{ }}. --}}
@props(['side' => 'in', 'author' => null, 'time' => null, 'image' => null])
@php $side = $side === 'out' ? 'out' : 'in'; @endphp
<div {{ $attributes->class(['pnl-bubble', 'pnl-bubble--' . $side]) }}>
    @if ($image)
        <a class="pnl-bubble__img" href="{{ \App\Admin\Support\SafeUrl::of($image) }}" target="_blank" rel="noopener"><img src="{{ \App\Admin\Support\SafeUrl::of($image) }}" alt="" loading="lazy"></a>
    @endif
    @if (trim((string) $slot) !== '')
        <div class="pnl-bubble__text" dir="auto">{{ $slot }}</div>
    @endif
    @if ($author || $time)
        <div class="pnl-bubble__meta">@if ($author)<span>{{ $author }}</span>@endif @if ($time)<time>{{ $time }}</time>@endif</div>
    @endif
</div>

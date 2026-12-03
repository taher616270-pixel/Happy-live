{{-- One tab of <x-panel::tabs>: href (a link) or pane (the id of the pane it shows); icon optional; active marks the current one. --}}
@props(['href' => null, 'pane' => null, 'icon' => null, 'active' => false, 'badge' => null])
@php $href = \App\Admin\Support\SafeUrl::of($href); @endphp
@php $classes = ['pnl-tab', 'is-active' => (bool) $active]; @endphp
@if ($href)
<a {{ $attributes->class($classes)->merge(['href' => $href, 'role' => 'tab', 'aria-selected' => $active ? 'true' : 'false']) }}>@if ($icon)<i class="{{ $icon }}"></i>@endif<span>{{ $slot }}</span>@if ($badge !== null)<span class="pnl-badge">{{ $badge }}</span>@endif</a>
@else
<button type="button" {{ $attributes->class($classes)->merge(['role' => 'tab', 'aria-selected' => $active ? 'true' : 'false', 'data-pane' => $pane]) }}>@if ($icon)<i class="{{ $icon }}"></i>@endif<span>{{ $slot }}</span>@if ($badge !== null)<span class="pnl-badge">{{ $badge }}</span>@endif</button>
@endif

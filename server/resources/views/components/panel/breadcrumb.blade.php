{{-- The panel's breadcrumb (docs/PANEL-UI-KIT.md): Home / section / page, built from the menu by App\Admin\Support\PanelBreadcrumb and drawn
     by the layout above every page. A page never draws its own title or breadcrumb. items: [['label' => ..., 'url' => ?string], ...]; the
     last one is the current page. On a phone it is one line that does not wrap: the steps between the first and the last collapse into a
     "..." button that opens them, and the current page is cut with an ellipsis. --}}
@props(['items' => []])
@php
    $items = array_values($items);
    $count = count($items);
    $middle = $count > 3 ? array_slice($items, 1, $count - 2, true) : [];
@endphp
@if ($count)
    <nav {{ $attributes->class(['pnl-crumbs']) }} aria-label="{{ __('Breadcrumb') }}">
        @foreach ($items as $i => $item)
            @php $isMid = array_key_exists($i, $middle); @endphp
            @if (! $loop->first)<span class="sep{{ $isMid ? ' pnl-crumbs__mid' : '' }}" aria-hidden="true"><i class="fa fa-chevron-right pnl-flip"></i></span>@endif
            @if ($i === 1 && $middle)
                <span class="pnl-pop pnl-crumbs__more" data-pop>
                    <button type="button" class="pnl-btn pnl-btn--ghost pnl-btn--icon" aria-haspopup="menu" aria-expanded="false" aria-label="{{ __('Show path') }}"><i class="fa fa-ellipsis-h" aria-hidden="true"></i></button>
                    <span class="pnl-menu" role="menu">
                        @foreach ($middle as $mid)
                            @if (! empty($mid['url']))<a href="{{ \App\Admin\Support\SafeUrl::of($mid['url']) }}">{{ $mid['label'] }}</a>@else<span class="pnl-menu__label">{{ $mid['label'] }}</span>@endif
                        @endforeach
                    </span>
                </span>
                <span class="sep pnl-crumbs__morefix" aria-hidden="true"><i class="fa fa-chevron-right pnl-flip"></i></span>
            @endif
            @if ($loop->last)
                <span aria-current="page" class="pnl-crumbs__cur">{{ $item['label'] }}</span>
            @elseif (! empty($item['url']))
                <a href="{{ \App\Admin\Support\SafeUrl::of($item['url']) }}" @class(['pnl-crumbs__mid' => $isMid])>{{ $item['label'] }}</a>
            @else
                <span @class(['pnl-crumbs__mid' => $isMid])>{{ $item['label'] }}</span>
            @endif
        @endforeach
    </nav>
@endif

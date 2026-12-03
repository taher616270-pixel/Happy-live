{{--
    One portal's sidebar, drawn from App\Admin\Menu\PortalMenu::items().
    $portal  which menu (a feature portal, a tenant panel or its preview)
    $items   the items to draw: already filtered by the account's permissions and by closed features
--}}
@php
    $portalMenu = app(\App\Admin\Menu\PortalMenu::class);
@endphp
@foreach($items as $link)
    @if(isset($link['children']))
        <li class="crs-tree crs-item">
            <a href="#" class="crs-link crs-toggle">
                @if(str_contains($link['icon'] ?? '', 'fa-'))
                    <i class="fa {{ $link['icon'] }} crs-icon" aria-hidden="true"></i>
                @else
                    <span class="crs-icon emoji-icon">{{ $link['icon'] }}</span>
                @endif
                <span class="crs-title">{{ __($link['title']) }}</span>
                <i class="fa fa-angle-left crs-arrow"></i>
            </a>
            <ul class="crs-submenu">
                @foreach($link['children'] as $child)
                    <li class="crs-item">
                        <a href="{{ $portalMenu->url($portal, $child['uri']) }}" class="crs-link crs-leaf">
                            @if(str_contains($child['icon'] ?? '', 'fa-'))
                                <i class="fa {{ $child['icon'] }} crs-icon" aria-hidden="true"></i>
                            @else
                                <span class="crs-icon emoji-icon">{{ $child['icon'] }}</span>
                            @endif
                            <span class="crs-title">{{ __($child['title']) }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>
        </li>
    @else
        <li class="crs-item">
            <a href="{{ $portalMenu->url($portal, $link['uri'] ?? '#') }}" class="crs-link crs-leaf">
                @if(str_contains($link['icon'] ?? '', 'fa-'))
                    <i class="fa {{ $link['icon'] }} crs-icon" aria-hidden="true"></i>
                @else
                    <span class="crs-icon emoji-icon">{{ $link['icon'] }}</span>
                @endif
                <span class="crs-title">{{ __($link['title']) }}</span>
            </a>
        </li>
    @endif
@endforeach

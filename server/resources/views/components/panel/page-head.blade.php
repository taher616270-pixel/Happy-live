{{-- The line under the breadcrumb that a page may need (docs/PANEL-UI-KIT.md): a sentence of description and the "actions" slot (buttons). The
     title and the breadcrumb are the layout's (App\Admin\Support\PanelBreadcrumb), so `title` here is only the page's name for screen readers.
     Without a description and without actions it draws nothing. --}}
@props(['title' => null, 'description' => null, 'crumbs' => []])
@if (($description !== null && $description !== '') || isset($actions))
    <div {{ $attributes->class(['pnl-pagehead-wrap']) }}>
        <div class="pnl-pagehead">
            <div>
                @if ($title)<h2 class="pnl-sr">{{ $title }}</h2>@endif
                @if ($description !== null && $description !== '')
                    <p>{{ $description }}</p>
                @endif
            </div>
            @isset($actions)
                <div class="pnl-actions">{{ $actions }}</div>
            @endisset
        </div>
    </div>
@endif

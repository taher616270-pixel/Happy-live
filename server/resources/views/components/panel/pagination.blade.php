{{-- The panel's pager (docs/PANEL-UI-KIT.md, design: the panel kit, toolbar-pagination-progress/SPEC.md): "Showing 21 to 40 of 248",
     an optional per-page select (perPage = [20, 50, 100]: a GET form that keeps the other query values) and the pager. At most 7 items are
     drawn (first, last, the current one and its neighbours, "…" between), previous/next flip in RTL. paginator: any Laravel paginator;
     a simple paginator (no total) draws previous/next only. Draws nothing when there is a single page and no per-page choice. --}}
@props(['paginator', 'perPage' => []])
@php
    $last = method_exists($paginator, 'lastPage') ? (int) $paginator->lastPage() : null;
    $current = (int) $paginator->currentPage();
    $pages = [];
    if ($last !== null && $last > 1) {
        $keep = match (true) {
            $last <= 7 => range(1, $last),
            $current <= 4 => [...range(1, 5), $last],
            $current >= $last - 3 => [1, ...range($last - 4, $last)],
            default => [1, $current - 1, $current, $current + 1, $last],
        };
        $prev = 0;
        foreach ($keep as $p) {
            if ($prev && $p > $prev + 1) {
                $pages[] = null;
            }
            $pages[] = $p;
            $prev = $p;
        }
    }
    $hasPages = $paginator->hasPages();
@endphp
@if ($hasPages || $perPage)
<div {{ $attributes->class(['pnl-pagination']) }}>
    @if (method_exists($paginator, 'total'))
        <span class="pnl-pager__range">{{ __('Showing :from to :to of :total', ['from' => $paginator->firstItem() ?? 0, 'to' => $paginator->lastItem() ?? 0, 'total' => $paginator->total()]) }}</span>
    @endif
    <div class="pnl-actions">
        @if ($perPage)
            <form method="get" class="pnl-selectwrap pnl-pagination__per">
                @foreach (array_filter(explode('&', http_build_query(request()->except([$paginator->getPageName(), 'per_page']))), 'strlen') as $pair)
                    @php [$key, $value] = array_map('urldecode', array_pad(explode('=', $pair, 2), 2, '')); @endphp
                    <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                @endforeach
                <select class="pnl-select" name="per_page" aria-label="{{ __('Per page') }}" data-autosubmit>
                    @foreach ($perPage as $n)
                        <option value="{{ (int) $n }}" @selected((int) $paginator->perPage() === (int) $n)>{{ __(':n / page', ['n' => (int) $n]) }}</option>
                    @endforeach
                </select>
            </form>
        @endif
        @if ($hasPages)
            <nav class="pnl-pager" aria-label="{{ __('Pagination') }}">
                @if ($paginator->onFirstPage())
                    <span class="is-off" aria-hidden="true"><i class="fa fa-angle-left pnl-flip"></i></span>
                @else
                    <a href="{{ $paginator->previousPageUrl() }}" rel="prev" aria-label="{{ __('Previous') }}"><i class="fa fa-angle-left pnl-flip" aria-hidden="true"></i></a>
                @endif
                @foreach ($pages as $p)
                    @if ($p === null)
                        <span class="is-gap" aria-hidden="true">…</span>
                    @elseif ($p === $current)
                        <span class="is-active" aria-current="page">{{ $p }}</span>
                    @else
                        <a href="{{ $paginator->url($p) }}">{{ $p }}</a>
                    @endif
                @endforeach
                @if ($paginator->hasMorePages())
                    <a href="{{ $paginator->nextPageUrl() }}" rel="next" aria-label="{{ __('Next') }}"><i class="fa fa-angle-right pnl-flip" aria-hidden="true"></i></a>
                @else
                    <span class="is-off" aria-hidden="true"><i class="fa fa-angle-right pnl-flip"></i></span>
                @endif
            </nav>
        @endif
    </div>
</div>
@endif

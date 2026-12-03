{{-- The Overview: the statistics SECTIONS of everything installed, in the order this administrator arranged them (App\Admin\Support\DashboardSections:
     the base's Users and Support sections, and every section a feature adds through the PanelSlots 'dashboard.section' place - the base knows none by name).
     It is a board (x-panel.board): "Customize" (platform administrators) turns on the tools to drag or hide every CARD and every section; the arrangement
     is kept for him alone. The space between sections and between blocks is the design's (.pnl-dash, the dashboard-stats kit). --}}
@php
    $arrangeable = ($statsBase ?? null) === 'admin' && \Encore\Admin\Facades\Admin::user() !== null;
    $adminId = $arrangeable ? (int) \Encore\Admin\Facades\Admin::user()->id : null;
    $sections = \App\Admin\Support\DashboardSections::for($adminId, $statsBase ?? null);
@endphp
<x-panel.board class="pnl-dash" :save-url="$arrangeable ? admin_url('dashboard-sections') : null" :layout="\App\Admin\Support\DashboardSections::layout($adminId)">
    @foreach($sections as $section)
        <section class="pnl-dsec{{ $section['hidden'] ? ' is-hidden' : '' }}" data-key="{{ $section['key'] }}" aria-label="{{ __($section['label']) }}">
            <header class="pnl-dsec__head">
                <div>
                    <h2 class="pnl-dsec__title"><i class="{{ $section['icon'] }}" aria-hidden="true"></i>{{ __($section['label']) }}</h2>
                    @if(! empty($section['desc']))<span class="pnl-dsec__desc">{{ __($section['desc']) }}</span>@endif
                </div>
                @if($arrangeable)
                    <div class="pnl-dsec__tools">
                        <button type="button" class="pnl-btn pnl-btn--ghost pnl-btn--icon pnl-btn--sm" data-dash-handle aria-label="{{ __('Drag to move') }}" title="{{ __('Drag to move') }}"><i class="fa fa-arrows" aria-hidden="true"></i></button>
                        <button type="button" class="pnl-btn pnl-btn--ghost pnl-btn--icon pnl-btn--sm" data-dash-toggle aria-label="{{ __('Hide') }}" title="{{ __('Hide') }}"><i class="fa fa-eye-slash" aria-hidden="true"></i></button>
                    </div>
                @endif
            </header>
            @unless($section['hidden'])
                <div class="pnl-dsec__body">@include($section['view'])</div>
            @endunless
        </section>
    @endforeach
</x-panel.board>

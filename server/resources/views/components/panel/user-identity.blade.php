{{-- The identity of a user (docs/PANEL-UI-KIT.md): his ID, and under it one line per `extra` = [[label, value], ...] (what an add-on says about him in its own words,
     from the slot profile.identity: ProfileFacts::identity()). The base knows the ID only. Every place that shows a user (the profile head, a cell, a drawer) draws it
     with this. ID is written in English in every language. A line is: the label with its colon (one isolate, its own direction), then the value (an LTR isolate), so a number never swaps places with the colon in RTL. --}}
@props(['id' => null, 'extra' => []])
@if (($id !== null && $id !== '') || $extra)
    <div {{ $attributes->class(['pnl-ident']) }}>
        @if ($id !== null && $id !== '')
            <div class="pnl-ident__row pnl-ident__row--id"><bdi dir="auto"><bdi dir="auto" class="pnl-ident__k">{{ __('ID') }}:</bdi> <bdi dir="ltr" class="pnl-num">{{ $id }}</bdi></bdi></div>
        @endif
        @foreach ($extra as [$label, $value])
            <div class="pnl-ident__row pnl-ident__row--extra"><bdi dir="auto"><bdi dir="auto" class="pnl-ident__k">{{ $label }}:</bdi> <bdi dir="ltr" class="pnl-num">{{ $value }}</bdi></bdi></div>
        @endforeach
    </div>
@endif

{{-- An activity log (docs/PANEL-UI-KIT.md, design: the panel kit, timeline/SPEC.md): the operation log, a conversation's replies, a user's activity.
     items = list of ['time' => Carbon|string, 'title' => .., 'body' => .., 'tone' => accent|success|warning|danger|neutral, 'by' => name, 'avatar' => url];
     grouped by day (Today / Yesterday / the date) when a time is a date. Time on the start side, a dot in the tone, title + body + who; on a phone the
     time moves under the text. Title and body are escaped (no HTML inside an entry). more = the URL of the older entries ("Load older").
     No items: the empty state ("No activity yet"). --}}
@props(['items' => [], 'more' => null, 'emptyTitle' => null])
@php
    $groups = [];
    foreach ($items as $item) {
        $time = $item['time'] ?? null;
        $at = $time instanceof \DateTimeInterface ? \Illuminate\Support\Carbon::instance($time) : (is_string($time) && preg_match('/^\d{4}-\d{2}-\d{2}/', $time) ? \Illuminate\Support\Carbon::parse($time) : null);
        $day = $at ? ($at->isToday() ? __('Today') : ($at->isYesterday() ? __('Yesterday') : $at->translatedFormat('j M Y'))) : '';
        $groups[$day][] = $item + ['at' => $at];
    }
    $tones = ['success', 'warning', 'danger', 'neutral'];
@endphp
@if ($groups)
<div {{ $attributes->class(['pnl-timelinewrap']) }}>
    @foreach ($groups as $day => $entries)
        @if ($day !== '')<div class="pnl-timeline__day">{{ $day }}</div>@endif
        <ul class="pnl-timeline">
            @foreach ($entries as $entry)
                @php $tone = in_array($entry['tone'] ?? null, $tones, true) ? $entry['tone'] : null; @endphp
                <li class="pnl-timeline__item" @if ($tone) data-tone="{{ $tone }}" @endif>
                    <span class="pnl-timeline__time">@if ($entry['at'])<time datetime="{{ $entry['at']->toIso8601String() }}"><bdi dir="ltr">{{ $entry['at']->format('H:i') }}</bdi></time>@else<bdi dir="ltr">{{ $entry['time'] ?? '' }}</bdi>@endif</span>
                    <span class="pnl-timeline__dot" aria-hidden="true"><i></i></span>
                    <div class="pnl-timeline__txt">
                        <div class="pnl-timeline__title">{{ $entry['title'] ?? '' }}</div>
                        @if (($entry['body'] ?? '') !== '')
                            <div class="pnl-timeline__body">{{ $entry['body'] }}</div>
                        @endif
                        @if (($entry['by'] ?? '') !== '')
                            <span class="pnl-timeline__by"><x-panel.avatar :src="$entry['avatar'] ?? null" :name="$entry['by']" size="xs" /><bdi>{{ $entry['by'] }}</bdi></span>
                        @endif
                    </div>
                </li>
            @endforeach
        </ul>
    @endforeach
    @if ($more)
        <div class="pnl-timeline__more"><a class="pnl-btn pnl-btn--secondary" href="{{ \App\Admin\Support\SafeUrl::of($more) }}">{{ __('Load older') }}</a></div>
    @endif
</div>
@else
    <x-panel.empty :title="$emptyTitle ?? __('No activity yet')" icon="fa fa-history">{{ __('New actions will show up here.') }}</x-panel.empty>
@endif

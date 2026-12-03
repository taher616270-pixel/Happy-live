{{-- Ranking > Podium frames: the first three places of each board, one row for each board. The picture inside the app is the default; an upload shows
     instead of it, and "Use the default" brings it back. One form holds every file; each reset is its own small form (a form cannot sit inside a form). --}}
@php
    $canEdit = ($admin = \Encore\Admin\Facades\Admin::user()) && ($admin->can('*') || $admin->can(\Modules\Ranking\Http\Controllers\RankingFramesController::PERMISSION));
@endphp
<div id="rankingFrames">
    @foreach ($rows as $row)
        @foreach ($row['icons'] as $icon)
            @if ($canEdit && isset($uploads[$icon['key']]))
                <form id="frame-reset-{{ md5($icon['key']) }}" action="{{ route('admin.ranking-frames.reset') }}" method="POST">@csrf<input type="hidden" name="key" value="{{ $icon['key'] }}"></form>
            @endif
        @endforeach
    @endforeach
    <form action="{{ route('admin.ranking-frames.update') }}" method="POST" enctype="multipart/form-data">
        @csrf
        <x-panel.form-section :title="__('Podium frames')" icon="fa fa-picture-o" :description="__('The frame inside the app is the default. A picture you upload here shows instead of it, in every theme, and the app picks it up the next time it starts.')">
            @foreach ($rows as $row)
                <h4 class="span-2 pnl-row-title" data-frames-row="{{ $row['row'] }}">{{ $row['title'] }}</h4>
                <div class="pnl-imgslots span-2">
                    @foreach ($row['icons'] as $icon)
                        @php
                            $uploaded = $uploads[$icon['key']] ?? null;
                            $shown = $uploaded ? \App\Support\AppIcons::link((string) $uploaded->path, (string) $uploaded->updated_at) : \App\Support\AppIcons::defaultUrl($icon);
                            $hint = __('Allowed: :formats, a :ratio picture, :min to :max pixels wide, up to :kb KB', ['formats' => strtoupper(implode(', ', $icon['formats'])), 'ratio' => $icon['ratio'][0] . ':' . $icon['ratio'][1], 'min' => $icon['min_width'], 'max' => $icon['max_width'], 'kb' => $icon['max_kb']]);
                        @endphp
                        <x-panel.image-slot :label="$icon['label']" :name="'icons[' . $icon['key'] . ']'" :is-default="$uploaded === null" :reset-form="$canEdit && $uploaded ? 'frame-reset-' . md5($icon['key']) : null" :hint="$hint">
                            @if ($shown !== '')
                                <img src="{{ $shown }}" alt="">
                            @else
                                <span class="pnl-hint">{{ __('Bundled in the app') }}</span>
                            @endif
                        </x-panel.image-slot>
                    @endforeach
                </div>
            @endforeach
        </x-panel.form-section>
        @if ($canEdit)
            <x-panel.save-bar attached :more="false" />
        @endif
    </form>
</div>

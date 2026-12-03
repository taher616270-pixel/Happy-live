<?php

namespace Modules\Live\Admin\Support;

use Illuminate\Support\Facades\Blade;

/** The cell of a live-streams grid that shows one stream: its cover as the kit's avatar, its title as a link, and its id. */
final class StreamCell
{
    public static function card(string $title, ?string $cover, int|string|null $id, ?string $href): string
    {
        return Blade::render(
            '<a @if ($safe) href="{{ $safe }}" @endif class="pnl-link-plain pnl-ucell"><x-panel.avatar size="lg" :src="$cover" :name="$title" /><span><bdi class="pnl-ucell__name">{{ $title }}</bdi><br><small>ID: {{ $id }}</small></span></a>',
            ['title' => $title, 'cover' => $cover, 'id' => $id, 'safe' => $href === null ? null : \App\Admin\Support\SafeUrl::of($href)]
        );
    }
}

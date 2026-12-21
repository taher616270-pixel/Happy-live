<?php

declare(strict_types=1);

namespace Modules\GamesUtd\Admin\Support;

use App\Models\User;
use Illuminate\Support\Facades\Blade;

/** The cells and notices of the games' report screens, drawn with the panel kit. */
final class GameCells
{
    /** A number won, lost or earned: success above zero, danger below, neutral at zero. */
    public static function amount(float|int|string|null $value, ?string $tone = null): string
    {
        $number = (float) $value;
        $tone ??= $number > 0 ? 'success' : ($number < 0 ? 'danger' : 'neutral');

        return Blade::render('<x-panel.badge :tone="$tone"><bdi dir="ltr">{{ $text }}</bdi></x-panel.badge>', ['tone' => $tone, 'text' => number_format($number)]);
    }

    /** A word with a tone (Win / Loss). */
    public static function label(string $text, string $tone): string
    {
        return Blade::render('<x-panel.badge :tone="$tone">{{ $text }}</x-panel.badge>', compact('text', 'tone'));
    }

    /** A game: its picture, name and id, linking to the game's screen. */
    public static function game(?string $name, int|string|null $id, string $href, ?string $image): string
    {
        return Blade::render(
            '<a href="{{ $href }}" class="pnl-ucell"><x-panel.avatar :src="$image" :name="$name" size="lg" /><span><bdi class="pnl-ucell__name">{{ $name }}</bdi><span class="pnl-ucell__ids"><span>ID: {{ $id }}</span></span></span></a>',
            ['href' => $href, 'name' => (string) $name, 'id' => $id, 'image' => $image]
        );
    }

    /** A player of a report row; a deleted player shows the id only. */
    public static function user(?User $user, ?string $uid = null): string
    {
        return Blade::render('<x-panel.user-cell :user="$user" :href="$href" :uid="$uid" />', ['user' => $user, 'href' => $user ? url('admin/users/' . $user->getKey()) : null, 'uid' => $uid]);
    }

    /** The button that opens the next screen of a report row. */
    public static function open(string $href, string $text): string
    {
        return Blade::render('<x-panel.button variant="primary" size="sm" icon="fa fa-eye" :href="$href">{{ $text }}</x-panel.button>', compact('href', 'text'));
    }

    public static function back(string $href): string
    {
        return Blade::render('<x-panel.button size="sm" icon="fa fa-arrow-left" :href="$href">{{ __("Back") }}</x-panel.button>', compact('href'));
    }

    public static function notice(string $tone, string $title, string $text): string
    {
        return Blade::render('<x-panel.alert :tone="$tone"><strong>{{ $title }}:</strong> {{ $text }}</x-panel.alert>', compact('tone', 'title', 'text'));
    }
}

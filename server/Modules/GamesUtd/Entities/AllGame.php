<?php

namespace Modules\GamesUtd\Entities;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AllGame extends Model
{
    /** A game of the catalogue. Type 3 is the only type the app's launcher can open. */
    public const TYPE_UTD_GAMES = 3;

    /**
     * The name an admin sees for a game's provider: its studio number («Games studio N»), or «Games studio» for an
     * unknown code.
     */
    public static function providerLabel(?string $code): string
    {
        return \Modules\GamesUtd\Support\ProviderStudios::label($code);
    }

    use HasFactory;
    use \App\Models\Concerns\TranslatableContent;

    /** One box in the default language; the other languages come from the translation screen. */
    protected function translatableFields(): array
    {
        return ['name' => ['max_length' => 191]];
    }

    protected $guarded = [];

    protected $casts = [
        'is_enable' => 'boolean',
    ];

    public function getScreenModeAttribute($value)
    {
        return $value === null ? 0 : $value;
    }
}

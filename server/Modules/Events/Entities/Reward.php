<?php

namespace Modules\Events\Entities;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Modules\Events\Support\HoldsPrizeTarget;

class Reward extends Model
{
    use HasFactory;
    use HoldsPrizeTarget;

    public const SURFACE = 'weekly_star';

    /** the two boards the weekly star ranks and pays on */
    public const SIDE_SENDER = 'sender';

    public const SIDE_RECEIVER = 'receiver';

    /** the places the weekly star pays to, and the prize tiers an admin sets (TOP 1, TOP 2-3, TOP 4-10): [first place, last place] */
    public const PLACES = 10;

    public const TIERS = [[1, 1], [2, 3], [4, 10]];

    protected $guarded = [];

    public function prizeSurface(): string
    {
        return self::SURFACE;
    }

    /** the first place this prize is paid to: its own range, or (a prize set before the ranges) the one place `level` names */
    public function placeFrom(): int
    {
        return (int) ($this->rank_from ?? $this->level);
    }

    /** the last place this prize is paid to */
    public function placeTo(): int
    {
        return (int) ($this->rank_to ?? $this->rank_from ?? $this->level);
    }

    public function paysPlace(int $place): bool
    {
        return $place >= $this->placeFrom() && $place <= $this->placeTo();
    }

    public function weeklyEvent()
    {
        return $this->belongsTo(WeeklyStar::class, 'weekly_star_id');
    }

    public function winners()
    {
        return $this->belongsToMany(Winner::class, 'winner_rewards', 'reward_id', 'winner_id');
    }

    /** the custom medal this row points at, read through the MedalCatalogue port (was the `customAchievement` relation) */
    public function medal(): ?array
    {
        return \App\Support\FeatureCalls::call('medals.of_row', null, $this, 'target', 'type');
    }

    public function newCollection(array $models = []): \Illuminate\Database\Eloquent\Collection
    {
        \App\Support\FeatureCalls::call('medals.warm_rows', null, $models, 'target', 'type');

        return parent::newCollection($models);
    }
}

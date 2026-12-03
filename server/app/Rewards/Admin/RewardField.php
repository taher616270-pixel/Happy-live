<?php

declare(strict_types=1);

namespace App\Rewards\Admin;

use App\Rewards\Rewards;
use App\Support\DayCount;
use Encore\Admin\Form;
use Encore\Admin\Grid;

/**
 * The one selector of a reward in the admin: the type select of a surface and, under each type, the field that names the item (or the typed
 * amount) and the days for the kinds that have them. A feature's reward form calls {@see add()} with the names of ITS columns instead of
 * building a select of its own, so a kind another feature registers is offered, validated, saved and shown with no line of that feature's.
 *
 * `$cols` maps the roles to the columns of the feature's table: `['type' => 'type', 'target' => 'target', 'days' => 'expire']` is the default;
 * `['type' => 'target_type', 'target' => 'target_id', 'days' => 'expire_days']` and `['type' => 'rewardable_type', ...]` are the others in use.
 * The model that stores the row uses {@see \App\Rewards\Concerns\HoldsRewardTarget}: Encore posts the field of every kind the form offers
 * (the ones that were not picked arrive empty), and the trait saves the column from the picked kind's field only.
 */
final class RewardField
{
    public const COLS = ['type' => 'type', 'target' => 'target', 'days' => 'expire'];

    /** the form field that names the item of a kind on a surface: its picker's field, `target_<type>` for an amount */
    public static function field(string $surface, string $type): string
    {
        return app(Rewards::class)->pickers($surface)[$type]['field'] ?? 'target_' . $type;
    }

    /** does a prize of this type last some days the admin gives (an amount, or an item with its own duration, does not) */
    public static function hasDays(string $surface, string $type): bool
    {
        return (bool) (app(Rewards::class)->pickers($surface)[$type]['days'] ?? false);
    }

    public static function add(Form $form, string $surface, array $cols = [], array $opts = []): void
    {
        $cols += self::COLS;
        $rewards = app(Rewards::class);
        $types = $rewards->options($surface);
        $pickers = $rewards->pickers($surface);
        $select = $form->select($cols['type'], trans('type'))->options($types)->rules('required|in:' . implode(',', array_keys($types)));
        foreach ($types as $type => $name) {
            $select->when((string) $type, function () use ($form, $type, $name, $pickers) {
                if ($picker = $pickers[$type] ?? null) {
                    $form->belongsTo($picker['field'], $picker['selectable'], $picker['label'])->rules('required');
                } else {
                    $form->number('target_' . $type, $name)->rules('required|integer|min:1');
                }
            });
        }
        $withDays = array_values(array_filter(array_map('strval', array_keys($types)), fn (string $type) => (bool) ($pickers[$type]['days'] ?? false)));
        if ($withDays !== []) {
            $select->when('in', $withDays, function () use ($form, $cols, $opts) {
                $form->duration($cols['days'], __('expire'))->maxDays(DayCount::maxDays())->default($opts['default_days'] ?? 1);
            });
        }
    }

    /** the name and picture of a stored reward in a grid column: its kind names it, in the language of the panel */
    public static function column(Grid $grid, string $surface, array $cols = []): void
    {
        $cols += self::COLS;
        $grid->column($cols['target'], trans('reward'))->display(function ($target) use ($cols) {
            $label = app(Rewards::class)->label((string) $this->{$cols['type']}, (string) $target);

            return e((string) ($label['name'] ?? ''));
        });
    }

    /**
     * What the form refuses in a reward it is asked to save, as field => messages: the days that are not days, and a reward that could not
     * be paid (a kind not served or not offered here, an item that is gone, a bad amount).
     *
     * @return array<string,list<string>>
     */
    public static function refusal(string $surface, string $type, mixed $target, mixed $days, array $cols = []): array
    {
        $cols += self::COLS;
        $hasDays = self::hasDays($surface, $type);
        if ($hasDays && ! DayCount::isValidDays($days)) {
            return [$cols['days'] => [(string) __('The reward days must be a whole number from 1 to :max', ['max' => DayCount::maxDays()])]];
        }
        $days = $hasDays && ! DayCount::isBlank($days) ? (int) $days : null;
        $reason = app(Rewards::class)->validate($surface, $type, is_scalar($target) ? (string) $target : '', $days);

        return $reason === null ? [] : [self::field($surface, $type) => [(string) __('This reward cannot be given: check the amount or the item')]];
    }
}

<?php

declare(strict_types=1);

namespace App\Rewards\Concerns;

use App\Rewards\Admin\RewardField;

/**
 * For a reward row whose admin form posts the field of every kind it offers: the form's own fields (a picker's field, `target_<type>`) all read
 * the one column the reward is stored in, and a save writes that column from the picked kind's field only. Encore hides the cascade groups
 * with a CSS class, not disabled, so the fields of the kinds the admin did not pick still arrive, as ''; an empty submission leaves the column alone.
 * The model says which reward surface it is paid on, and (when its columns are not `type`, `target`, `expire`) which columns hold the reward.
 */
trait HoldsRewardTarget
{
    abstract public function rewardSurface(): string;

    /** @return array{type:string,target:string,days:string} */
    public function rewardColumns(): array
    {
        return RewardField::COLS;
    }

    public function getAttribute($key)
    {
        return $this->isRewardFormField((string) $key) ? parent::getAttribute($this->rewardColumns()['target']) : parent::getAttribute($key);
    }

    /** a name the form posts a kind's item under, and that is not one of the row's own columns */
    private function isRewardFormField(string $key): bool
    {
        return ! in_array($key, $this->rewardColumns(), true) && preg_match('/^target(?:\d+|_[a-z_]+)$/', $key) === 1;
    }

    public static function bootHoldsRewardTarget(): void
    {
        $resolve = function ($model) {
            $cols = $model->rewardColumns();
            $value = request(RewardField::field($model->rewardSurface(), (string) $model->{$cols['type']}));
            if ($value !== null && $value !== '') {
                $model->{$cols['target']} = $value;
            }
            foreach (array_keys($model->getAttributes()) as $name) {
                if ($model->isRewardFormField($name)) {
                    unset($model->{$name});
                }
            }
        };

        static::creating($resolve);
        static::updating($resolve);
    }
}

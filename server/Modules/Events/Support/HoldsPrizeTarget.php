<?php

declare(strict_types=1);

namespace Modules\Events\Support;

/**
 * For a prize row whose admin form posts the field of every kind it offers: the form's own fields (a picker's field, `target_<type>`) all read
 * the one column the prize is stored in, and a save writes that column from the picked kind's field only. Encore hides the cascade groups
 * with a CSS class, not disabled, so the fields of the kinds the admin did not pick still arrive, as ''; an empty submission leaves the column alone.
 * The model says which reward surface it is paid on.
 */
trait HoldsPrizeTarget
{
    abstract public function prizeSurface(): string;

    public function getAttribute($key)
    {
        return self::isPrizeFormField((string) $key) ? parent::getAttribute('target') : parent::getAttribute($key);
    }

    private static function isPrizeFormField(string $key): bool
    {
        return (bool) preg_match('/^target(?:\d+|_[a-z_]+)$/', $key);
    }

    public static function bootHoldsPrizeTarget(): void
    {
        $resolve = function ($model) {
            $value = request(EventPrizes::field($model->prizeSurface(), (string) $model->type));
            if ($value !== null && $value !== '') {
                $model->target = $value;
            }
            foreach (array_keys($model->getAttributes()) as $name) {
                if (self::isPrizeFormField($name)) {
                    unset($model->{$name});
                }
            }
        };

        static::creating($resolve);
        static::updating($resolve);
    }
}

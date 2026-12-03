<?php

namespace App\Models\Builders;

use App\Support\SettingsGuard;
use Closure;
use Illuminate\Database\Eloquent\Builder;

/**
 * Setting::firstOrNew / firstOrCreate / updateOrCreate look the row up with `where key = ?`, and settings.key is
 * utf8mb4_unicode_ci: a lookalike spelling (accent, fullwidth, zero-width space, trailing space) FINDS the real row, and the
 * model that comes back carries the real key - so Setting::saving never sees the spelling that was asked for. The key a
 * caller names is checked here, before the lookup.
 */
class SettingBuilder extends Builder
{
    public function firstOrNew(array $attributes = [], Closure|array $values = [])
    {
        $this->assertNamedKey($attributes);

        return parent::firstOrNew($attributes, $values);
    }

    public function firstOrCreate(array $attributes = [], Closure|array $values = [])
    {
        $this->assertNamedKey($attributes);

        return parent::firstOrCreate($attributes, $values);
    }

    public function createOrFirst(array $attributes = [], Closure|array $values = [])
    {
        $this->assertNamedKey($attributes);

        return parent::createOrFirst($attributes, $values);
    }

    public function updateOrCreate(array $attributes, Closure|array $values = [])
    {
        $this->assertNamedKey($attributes);

        return parent::updateOrCreate($attributes, $values);
    }

    /**
     * `->value('value')` selects the one column, and an envelope is opened for the key of ITS row: the key comes with it, so a cipher
     * moved from another row does not open here.
     */
    public function value($column)
    {
        if ($column === 'value') {
            return $this->first(['key', 'value'])?->value;
        }

        return parent::value($column);
    }

    /** the same for pluck('value'[, key]): each value is opened for the key of its own row */
    public function pluck($column, $key = null)
    {
        if ($column !== 'value') {
            return parent::pluck($column, $key);
        }

        $keyColumn = $key === null ? null : \Illuminate\Support\Str::afterLast((string) $key, '.');
        $out = [];
        foreach ($this->toBase()->get(array_values(array_unique(array_filter(['key', 'value', $keyColumn])))) as $row) {
            $value = \App\Support\Secrets\SecretVault::reveal($row->key, $row->value);
            if ($keyColumn === null) {
                $out[] = $value;
            } else {
                $out[$row->{$keyColumn}] = $value;
            }
        }

        return collect($out);
    }

    /** @param  array<string, mixed>  $attributes */
    private function assertNamedKey(array $attributes): void
    {
        if (array_key_exists('key', $attributes)) {
            SettingsGuard::assertWritableKey(is_string($attributes['key']) ? $attributes['key'] : '');
        }
    }
}

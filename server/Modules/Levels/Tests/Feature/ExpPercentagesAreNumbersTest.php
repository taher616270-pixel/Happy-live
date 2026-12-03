<?php

namespace Modules\Levels\Tests\Feature;

use App\Models\Config as AppConfigRow;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Modules\Levels\Support\ExpPercentages;
use Tests\TestCase;

/**
 * #657: api/user-levels exp_charge must be numbers
 * whether the settings rows exist (string column value) or not (fallback 1).
 */
class ExpPercentagesAreNumbersTest extends TestCase
{
    use DatabaseTransactions;

    private const KEYS = ['exp_charge_percentage'];

    private function fresh(): array
    {
        Cache::forget('exp_percentages');
        Cache::forget('all_configs');

        return ExpPercentages::get();
    }

    public function test_rows_present_come_back_as_floats(): void
    {
        foreach (self::KEYS as $key) {
            AppConfigRow::query()->where('name', $key)->delete();
            AppConfigRow::query()->create(['name' => $key, 'value' => '0.2']);
        }

        $out = $this->fresh();

        $this->assertSame(0.2, $out['exp_charge_percentage']);
        $this->assertSame(['exp_charge_percentage'], array_keys($out), 'only the charge rate is this feature\'s');
        foreach (self::KEYS as $key) {
            $this->assertIsFloat($out[$key], $key);
        }
    }

    public function test_rows_absent_come_back_as_numbers(): void
    {
        AppConfigRow::query()->whereIn('name', self::KEYS)->delete();

        $out = $this->fresh();

        foreach (self::KEYS as $key) {
            $this->assertIsNumeric($out[$key], $key);
            $this->assertFalse(is_string($out[$key]), $key);
            $this->assertSame(1.0, (float) $out[$key]);
        }
    }

    public function test_stale_string_cache_is_normalised_on_read(): void
    {
        Cache::put('exp_percentages', array_fill_keys(self::KEYS, '0.5'), 60);

        $out = ExpPercentages::get();

        foreach (self::KEYS as $key) {
            $this->assertSame(0.5, $out[$key], $key);
        }
    }
}

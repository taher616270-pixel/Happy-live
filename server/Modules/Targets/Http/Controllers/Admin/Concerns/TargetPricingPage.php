<?php

declare(strict_types=1);

namespace Modules\Targets\Http\Controllers\Admin\Concerns;

use App\Admin\Support\PanelActor;
use Modules\Targets\Support\TargetSplit;

/**
 * What the three target pages share (the system is chosen in one place, the levels and the unit are set each in its own):
 * the platform admin only, the system that is live, the coin price the dollars are worked out at, and the four percentages.
 */
trait TargetPricingPage
{
    private function requirePlatformAdmin(): void
    {
        if (! PanelActor::isPlatformAdmin()) {
            abort(403, 'Only platform administrators may read or change the target settings.');
        }
    }

    private function unitsAreLive(): bool
    {
        return \Modules\Targets\Services\Earnings\UnitTargetSystem::isUnit();
    }

    /** the four percentages of a posted row, trimmed: host, agency, bd, app */
    private function postedPercents(array $row, bool $bdInstalled): array
    {
        $read = fn (string $key) => is_scalar($row[$key] ?? null) ? trim((string) $row[$key]) : '';

        return [
            'host' => $read('host_percent'),
            'agency' => $read('agency_percent'),
            'bd' => $bdInstalled ? $read('bd_percent') : '0',
            'app' => $read('app_percent'),
        ];
    }

    /**
     * The four percentages of one row: each 0-100 at two decimals, the host above 0, together exactly 100. Without the BD add-on the BD
     * has no share (its field is not on the page; whatever is posted for it is not read).
     *
     * @return array<string, string> error key => message
     */
    private function percentErrors(array $percents, string $prefix, array $words = []): array
    {
        $errors = [];
        foreach (['host', 'agency', 'bd', 'app'] as $part) {
            if (! TargetSplit::isPercent($percents[$part])) {
                $errors["{$prefix}.{$part}_percent"] = __('agency_target_percent_invalid', $words);
            }
        }
        if ($errors !== []) {
            return $errors;
        }
        if (bccomp($percents['host'], '0', TargetSplit::PERCENT_SCALE) <= 0) {
            return ["{$prefix}.host_percent" => __('agency_target_host_percent_positive', $words)];
        }
        if (! TargetSplit::sumsTo100($percents['host'], $percents['agency'], $percents['bd'], $percents['app'])) {
            return ["{$prefix}.app_percent" => __('agency_target_percents_sum_100', $words)];
        }

        return [];
    }

    /** a percentage as the page shows it: no trailing zeros */
    private function percentText($value): string
    {
        $value = trim((string) ($value ?? ''));

        return is_numeric($value) ? rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.') : '';
    }

    /** the percentage $amount is of $value (a level or a unit typed in dollars before), for reading only */
    private function percentOf($amount, string $value): string
    {
        return bccomp($value, '0', TargetSplit::AMOUNT_SCALE) > 0
            ? $this->percentText(bcdiv(bcmul((string) ($amount ?? '0'), '100', 6), $value, 2))
            : '';
    }

    private function isWholeNumber(string $value): bool
    {
        return preg_match('/^\d{1,16}$/', $value) === 1 && bccomp($value, (string) self::$maxDiamonds) <= 0;
    }

    /** the most diamonds a level or a unit names (9e15 everywhere) */
    private static int $maxDiamonds = 9_000_000_000_000_000;

    /** the digits of a number typed with thousands separators (the page groups them: 10,000,000) */
    private function digitsOf(string $value): string
    {
        return preg_match('/^[\d,\s\x{066C}\x{060C}]+$/u', $value) === 1 ? preg_replace('/[^\d]/', '', $value) : $value;
    }
}

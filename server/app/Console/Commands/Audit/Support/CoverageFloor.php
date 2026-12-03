<?php

namespace App\Console\Commands\Audit\Support;

/**
 * "Green" is only information if you also know how much was looked at.
 *
 * An RBAC guard sweep once reported a clean surface after opening a
 * third of it: the rest had been skipped silently, so the clean result was
 * about routes nobody visited. A red result would have been more useful, and
 * cheaper, than the green one that was believed.
 *
 * Every audit tool in this namespace therefore reports (seen / target) and
 * refuses to hand back a success exit code when the ratio drops under the
 * floor. A tool that cannot say what it covered has not finished running.
 */
final class CoverageFloor
{
    /** A run that inspected less than this share of its targets is not a run. */
    public const DEFAULT_MIN_RATIO = 0.5;

    private int $target = 0;

    private int $seen = 0;

    /** @var array<string, int> reason => count, for the "why was it skipped" line */
    private array $skipped = [];

    /**
     * Targets that could not exist, as opposed to targets that were missed.
     *
     * Kept apart from both the numerator and the denominator, and still
     * printed. Asking for page 2 of a one-page grid is not a gap in coverage,
     * it is a request with no meaning - but folding it silently into "seen"
     * would inflate the ratio, and folding it into "skipped" would sink a run
     * that had in fact inspected everything there was.
     *
     * @var array<string, int>
     */
    private array $notApplicable = [];

    public function __construct(
        private readonly string $label,
        private readonly float $minRatio = self::DEFAULT_MIN_RATIO,
    ) {
    }

    public function addTarget(int $n = 1): void
    {
        $this->target += $n;
    }

    public function addSeen(int $n = 1): void
    {
        $this->seen += $n;
    }

    public function addSkipped(string $reason, int $n = 1): void
    {
        $this->skipped[$reason] = ($this->skipped[$reason] ?? 0) + $n;
    }

    public function addNotApplicable(string $reason, int $n = 1): void
    {
        $this->notApplicable[$reason] = ($this->notApplicable[$reason] ?? 0) + $n;
    }

    public function target(): int
    {
        return $this->target;
    }

    public function seen(): int
    {
        return $this->seen;
    }

    public function ratio(): float
    {
        return $this->target === 0 ? 0.0 : $this->seen / $this->target;
    }

    /**
     * Zero targets is a failure, not a vacuous success: it means the tool
     * looked for work and found none, which is what a broken selector does.
     */
    public function passed(): bool
    {
        return $this->target > 0 && $this->ratio() >= $this->minRatio;
    }

    public function summary(): string
    {
        return sprintf(
            '%s: %d/%d (%.1f%%), floor %.0f%%',
            $this->label,
            $this->seen,
            $this->target,
            $this->ratio() * 100,
            $this->minRatio * 100
        );
    }

    public function failureMessage(): string
    {
        if ($this->target === 0) {
            return sprintf(
                'COVERAGE FAILURE [%s]: zero targets selected. The tool found nothing to '
                . 'inspect, which is a broken selector, not a clean surface.',
                $this->label
            );
        }

        return sprintf(
            "COVERAGE FAILURE [%s]: only %d of %d targets were inspected (%.1f%%, floor %.0f%%).\n"
            . "A result over this little of the surface says nothing about the rest.%s",
            $this->label,
            $this->seen,
            $this->target,
            $this->ratio() * 100,
            $this->minRatio * 100,
            $this->skippedBreakdown()
        );
    }

    public function skippedBreakdown(): string
    {
        $out = '';

        if ($this->skipped !== []) {
            arsort($this->skipped);

            $out .= "\nnot inspected, by reason (counts against coverage):";
            foreach ($this->skipped as $reason => $count) {
                $out .= sprintf("\n  %-46s %d", $reason, $count);
            }
        }

        if ($this->notApplicable !== []) {
            arsort($this->notApplicable);

            $out .= "\nnot applicable (excluded from the denominator, listed so you can check that):";
            foreach ($this->notApplicable as $reason => $count) {
                $out .= sprintf("\n  %-46s %d", $reason, $count);
            }
        }

        return $out;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        arsort($this->skipped);
        arsort($this->notApplicable);

        return [
            'label'          => $this->label,
            'target'         => $this->target,
            'seen'           => $this->seen,
            'ratio'          => round($this->ratio(), 4),
            'min_ratio'      => $this->minRatio,
            'passed'         => $this->passed(),
            'skipped'        => $this->skipped,
            'not_applicable' => $this->notApplicable,
        ];
    }
}

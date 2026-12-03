<?php

namespace App\Enums;

/** The only durations the panel offers. Values are hours; null = permanent. */
enum BanDuration: string
{
    case ONE_HOUR = '1h';
    case SIX_HOURS = '6h';
    case ONE_DAY = '1d';
    case THREE_DAYS = '3d';
    case ONE_WEEK = '1w';
    case ONE_MONTH = '1m';
    case PERMANENT = 'permanent';

    /**
     * What bans.duration holds for a permanent ban. Several readers still ask
     * "created_at + duration HOUR > now()"; ~100 years keeps them right.
     */
    public const PERMANENT_HOURS = 876000;

    /**
     * A row with no expires_at and at least this many hours (ten years) is
     * permanent. Below it, a row not yet backfilled ends at created_at + duration.
     */
    public const PERMANENT_FROM_HOURS = 87600;

    /** The longest custom length the panel accepts (365 days). */
    public const CUSTOM_MAX_HOURS = 8760;

    public function hours(): ?int
    {
        return match ($this) {
            self::ONE_HOUR => 1,
            self::SIX_HOURS => 6,
            self::ONE_DAY => 24,
            self::THREE_DAYS => 72,
            self::ONE_WEEK => 168,
            self::ONE_MONTH => 720,
            self::PERMANENT => null,
        };
    }

    /** bans.duration for this choice. */
    public function durationColumn(): int
    {
        return $this->hours() ?? self::PERMANENT_HOURS;
    }
}

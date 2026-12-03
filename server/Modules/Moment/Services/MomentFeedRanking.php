<?php

namespace Modules\Moment\Services;

/**
 * The ranking of the moments feed: every number of it is here and nowhere else (the owner's decision: it is the feature's algorithm, not a panel setting).
 *
 *   points = likes x LIKE + comments x COMMENT + shares x SHARE + views x VIEW + GIFT_LOG_FACTOR x log10(1 + the coins of the gifts on the moment)
 *   score  = points / (age in hours + AGE_OFFSET_HOURS) ^ AGE_EXPONENT
 *
 * The gifts count by their coins in a logarithm (10 coins about 2 points, a thousand about 6, a million about 12), so one huge gift cannot keep a moment on top; a follow has no points.
 */
final class MomentFeedRanking
{
    public const LIKE = 1.0;

    public const COMMENT = 2.0;

    public const SHARE = 3.0;

    public const VIEW = 0.1;

    /** the gifts: GIFT_LOG_FACTOR x log10(1 + the coins of all the gifts on the moment): no cap, and a bigger gift always earns more than a smaller one */
    public const GIFT_LOG_FACTOR = 2.0;

    public const AGE_OFFSET_HOURS = 2.0;

    public const AGE_EXPONENT = 1.5;

    /** a refresh draws at random from the best of this many moments by score */
    public const POOL = 100;

    /** a moment shown to the viewer within this many hours is not shown again while others are left */
    public const SEEN_HOURS = 24;

    /** one place of every this many is kept for a moment of the last FRESH_HOURS (it has had no time to earn points), and one for a classic */
    public const SLOT_BLOCK = 5;

    public const FRESH_SLOT = 4;

    public const CLASSIC_SLOT = 2;

    public const FRESH_HOURS = 6;

    /** a classic is a moment of the highest points whatever its age; the viewer has not been shown it within this many days */
    public const CLASSIC_UNSEEN_DAYS = 7;

    public const MAX_PER_AUTHOR_PER_PAGE = 2;

    /** the scheduled rescore renews the score of the moments of this many days; an older moment's score is too small to change an order and its points move with its events */
    public const RESCORE_DAYS = 30;

    /** the moments a refresh keeps in its session at most, the unseen first */
    public const SESSION_CACHE_MINUTES = 60;

    public static function points(int $likes, int $comments, int $shares, int $views, int $giftCoins): float
    {
        return $likes * self::LIKE + $comments * self::COMMENT + $shares * self::SHARE + $views * self::VIEW
            + self::giftPoints($giftCoins);
    }

    /** the points of the gifts of one moment from their coins; the one place this is worked out */
    public static function giftPoints(int $coins): float
    {
        return self::GIFT_LOG_FACTOR * log10(1 + max(0, $coins));
    }

    /** the same as giftPoints, for a statement that works on a column of coins: [sql, bindings] */
    public static function giftPointsSql(string $coinsColumn): array
    {
        return ['? * log10(1 + ' . $coinsColumn . ')', [self::GIFT_LOG_FACTOR]];
    }

    public static function score(float $points, float $ageHours): float
    {
        return $points / (max(0.0, $ageHours) + self::AGE_OFFSET_HOURS) ** self::AGE_EXPONENT;
    }

    /** 'fresh', 'classic' or 'score': what the place number $position (from 0) of the session is kept for */
    public static function slot(int $position): string
    {
        return match ($position % self::SLOT_BLOCK) {
            self::FRESH_SLOT => 'fresh',
            self::CLASSIC_SLOT => 'classic',
            default => 'score',
        };
    }
}

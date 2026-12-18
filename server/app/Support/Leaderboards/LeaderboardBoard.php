<?php

declare(strict_types=1);

namespace App\Support\Leaderboards;

use App\Contracts\LeaderboardReader;

/**
 * One board a feature adds to the public boards: data only, no drawing and no ordering. The field names here are the
 * JSON keys the app reads.
 */
final class LeaderboardBoard
{
    public const PERIODS = ['hour', 'day', 'week', 'month', 'year'];
    public const SCOPES = ['global', 'receiver'];

    /** @var list<string> */
    public readonly array $periods;

    /** @param list<string> $periods */
    private function __construct(
        public readonly string $section,
        public readonly string $titleKey,
        public readonly ?int $legacyClass,
        array $periods,
        public readonly string $scope,
        public readonly string $sourceKind,
        public readonly ?string $feed,
        public readonly ?string $history,
        public readonly ?string $reader,
        public readonly ?string $memberCard,
        public readonly bool $reward,
    ) {
        if (preg_match('/\A[a-z][a-z0-9_]{1,31}\z/D', $section) !== 1) {
            throw new \InvalidArgumentException("not a board section: {$section}");
        }
        if (preg_match('/\A[a-z][a-z0-9_]*::[A-Za-z0-9_.\-]+\z/D', $titleKey) !== 1) {
            throw new \InvalidArgumentException("board '{$section}': title_key must be <feature>::<key>, got '{$titleKey}'");
        }
        if ($legacyClass !== null && ($legacyClass < 1 || $legacyClass > 6)) {
            throw new \InvalidArgumentException("board '{$section}': legacy_class is 1-6 or null");
        }
        if ($periods === [] || array_values($periods) !== $periods || array_diff($periods, self::PERIODS) !== [] || count(array_unique($periods)) !== count($periods)) {
            throw new \InvalidArgumentException("board '{$section}': periods must be a non-empty list of " . implode('/', self::PERIODS) . ', no repeats');
        }
        if (! in_array($scope, self::SCOPES, true)) {
            throw new \InvalidArgumentException("board '{$section}': scope is global or receiver");
        }
        if ($memberCard !== null && preg_match('/\A[a-z][a-z0-9_]{1,31}\z/D', $memberCard) !== 1) {
            throw new \InvalidArgumentException("board '{$section}': member_card is a kind name or null");
        }
        $this->periods = $periods;
    }

    /**
     * Points come from RankingFeed (live) and ScoreHistory (history) under these section names. A `receiver` board cannot be fed this way
     * (the feed has no member filter), so it needs {@see reader()}.
     *
     * @param list<string> $periods
     */
    public static function fromFeed(string $section, string $titleKey, array $periods, string $feed, ?string $history = null, ?int $legacyClass = null, ?string $memberCard = null, bool $reward = false): self
    {
        foreach ([$feed, $history ?? $feed] as $name) {
            if (preg_match('/\A[a-z][a-z0-9_]{1,31}\z/D', $name) !== 1) {
                throw new \InvalidArgumentException("board '{$section}': not a feed section name: {$name}");
            }
        }

        return new self($section, $titleKey, $legacyClass, $periods, 'global', 'feed', $feed, $history ?? $feed, null, $memberCard, $reward);
    }

    /**
     * Points come from a read function of the feature ({@see LeaderboardReader}); the one source that can be filtered by a member.
     *
     * @param class-string<LeaderboardReader> $reader
     * @param list<string> $periods
     */
    public static function reader(string $section, string $titleKey, array $periods, string $reader, string $scope = 'global', ?int $legacyClass = null, ?string $memberCard = null, bool $reward = false): self
    {
        if (! is_subclass_of($reader, LeaderboardReader::class)) {
            throw new \InvalidArgumentException("board '{$section}': {$reader} is not a LeaderboardReader");
        }

        return new self($section, $titleKey, $legacyClass, $periods, $scope, 'reader', null, null, $reader, $memberCard, $reward);
    }

    /** the fields the app reads (no source: that is the server's business) */
    public function forApp(): array
    {
        return [
            'section' => $this->section,
            'title_key' => $this->titleKey,
            'legacy_class' => $this->legacyClass,
            'periods' => $this->periods,
            'scope' => $this->scope,
            'member_card' => $this->memberCard,
            'reward' => $this->reward,
        ];
    }

    /** every field, source included */
    public function toArray(): array
    {
        return $this->forApp() + ['source' => $this->sourceKind === 'feed'
            ? ['kind' => 'feed', 'feed' => $this->feed, 'history' => $this->history]
            : ['kind' => 'reader', 'reader' => $this->reader]];
    }
}

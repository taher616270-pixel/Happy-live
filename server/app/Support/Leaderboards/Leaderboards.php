<?php

declare(strict_types=1);

namespace App\Support\Leaderboards;

use App\Contracts\LeaderboardReader;

/**
 * The one list of boards the features add to the public boards (the shape of one: LeaderboardBoard). DATA ONLY: this
 * class orders nothing, counts nothing and pays nothing. Whoever shows boards reads the list; a server where nobody does keeps a list nobody reads,
 * and a feature that registers never asks whether that someone is installed:
 *
 *   $this->callAfterResolving(Leaderboards::class, fn (Leaderboards $boards) => $boards->register('gifts', LeaderboardBoard::fromFeed(...)));
 *
 * One section belongs to one feature: another owner (or another definition) taking a section is a LogicException at boot; the same owner with the
 * same definition again is the same registration. `reward` is a flag the paying side reads, it pays nothing by itself.
 */
final class Leaderboards
{
    /** @var array<string,array{owner:string,board:LeaderboardBoard}> section => registration, in the order registered */
    private array $boards = [];

    public function register(string $owner, LeaderboardBoard $board): void
    {
        if (preg_match('/\A[a-z][a-z0-9_]*\z/D', $owner) !== 1) {
            throw new \InvalidArgumentException("not a board owner: {$owner}");
        }
        $taken = $this->boards[$board->section] ?? null;
        if ($taken !== null && ($taken['owner'] !== $owner || $taken['board']->toArray() !== $board->toArray())) {
            throw new \LogicException("board '{$board->section}' is already registered by '{$taken['owner']}' (second registration by '{$owner}')");
        }
        if ($taken === null && $board->legacyClass !== null) {
            foreach ($this->boards as $row) {
                if ($row['board']->legacyClass === $board->legacyClass) {
                    throw new \LogicException("legacy_class {$board->legacyClass} is already used by board '{$row['board']->section}' (second use by '{$board->section}')");
                }
            }
        }
        $this->boards[$board->section] = ['owner' => $owner, 'board' => $board];
    }

    /** @return list<LeaderboardBoard> in the order registered */
    public function all(): array
    {
        return array_values(array_map(static fn (array $row): LeaderboardBoard => $row['board'], $this->boards));
    }

    public function find(string $section): ?LeaderboardBoard
    {
        return ($this->boards[$section] ?? null)['board'] ?? null;
    }

    public function ownerOf(string $section): ?string
    {
        return ($this->boards[$section] ?? null)['owner'] ?? null;
    }

    /** the board of the old numeric class (the old app asks by number) */
    public function byLegacyClass(int $class): ?LeaderboardBoard
    {
        foreach ($this->boards as $row) {
            if ($row['board']->legacyClass === $class) {
                return $row['board'];
            }
        }

        return null;
    }

    /** the read function of a `reader` board; null for a feed board or a section nobody registered */
    public function readerOf(string $section): ?LeaderboardReader
    {
        $board = $this->find($section);

        return $board?->reader === null ? null : app($board->reader);
    }

    /** @return array{boards:list<array>} what is sent to the app: the list, without the source */
    public function forApp(): array
    {
        return ['boards' => array_map(static fn (LeaderboardBoard $b): array => $b->forApp(), $this->all())];
    }
}

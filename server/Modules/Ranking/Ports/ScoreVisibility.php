<?php

declare(strict_types=1);

namespace Modules\Ranking\Ports;

/**
 * "May this viewer see this absolute score?": the one rule every board row obeys, asked by the features that draw rows
 * (agencies, tribes) without naming the ranking feature. A score is money-shaped: it ships to the member themselves and to the
 * people who run the member's agency, and to nobody else.
 *
 * The ranking feature binds the real one (per viewer, request-scoped); a base without it binds HiddenScores, which answers no
 * to everything - a board nobody serves shows no score, never the wrong one.
 */
interface ScoreVisibility
{
    public function isSelf(int|string|null $memberId): bool;

    public function maySeeScoreOf(int|string|null $memberId, int|string|null $memberAgencyId = null): bool;

    public function maySeeAgencyScore(int|string|null $agencyId): bool;
}

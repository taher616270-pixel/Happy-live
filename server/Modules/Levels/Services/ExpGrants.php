<?php

declare(strict_types=1);

namespace Modules\Levels\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Levels\Contracts\LevelTierCatalog;
use Modules\Levels\Support\LevelCenter;

/**
 * Exp given by hand from the panel. It is always POINTS added through ExpAwarder (the one writer of a user's exp); the level is never set.
 * The page may ask in levels: the points the user still needs to reach that level are worked out here and then granted as points.
 */
final class ExpGrants
{
    public const LADDERS = ['wealth' => 2, 'charm' => 1];

    private const TOTAL = ['wealth' => 'total_sender_diamonds', 'charm' => 'total_received_diamonds'];

    public const MAX_POINTS = 1_000_000_000;

    public function __construct(private readonly ExpAwarder $awarder, private readonly LevelTierCatalog $catalog) {}

    public static function source(string $ladder): string
    {
        return 'levels.admin_' . $ladder;
    }

    public function currentExp(User $user, string $ladder): int
    {
        return (int) floor((float) $user->{self::TOTAL[$ladder]});
    }

    public function levelOf(string $ladder, int $exp): int
    {
        return LevelCenter::levelForExp(self::LADDERS[$ladder], $exp) ?? 0;
    }

    public function topLevel(string $ladder): ?int
    {
        $ladderRows = $this->catalog->byType(self::LADDERS[$ladder]);

        return $ladderRows === [] ? null : end($ladderRows)->level;
    }

    /** What the user would be after $points more points. */
    public function levelAfterPoints(User $user, string $ladder, int $points): array
    {
        $exp = $this->currentExp($user, $ladder);

        return [
            'exp' => $exp,
            'level' => $this->levelOf($ladder, $exp),
            'points' => $points,
            'level_after' => $this->levelOf($ladder, $exp + max(0, $points)),
        ];
    }

    /**
     * The points that take the user to $level. status: ok | not_higher (the level is not above the current one: a grant only adds, so nothing to grant)
     * | capped (above the last level: it stops at the last one) | no_ladder.
     */
    public function pointsForLevel(User $user, string $ladder, int $level): array
    {
        $exp = $this->currentExp($user, $ladder);
        $current = $this->levelOf($ladder, $exp);
        $top = $this->topLevel($ladder);
        if ($top === null) {
            return ['status' => 'no_ladder', 'exp' => $exp, 'level' => $current, 'points' => 0, 'level_after' => $current];
        }

        $status = 'ok';
        if ($level > $top) {
            $level = $top;
            $status = 'capped';
        }
        if ($level <= $current) {
            return ['status' => 'not_higher', 'exp' => $exp, 'level' => $current, 'points' => 0, 'level_after' => $current];
        }

        $tier = $this->catalog->find(self::LADDERS[$ladder], $level);
        $points = $tier === null ? 0 : max(0, (int) ceil((float) $tier->exp) - $exp);

        return ['status' => $status, 'exp' => $exp, 'level' => $current, 'points' => $points, 'level_after' => $this->levelOf($ladder, $exp + $points), 'target_level' => $level];
    }

    /** @return array{given:int, level_before:int, level_after:int} given = 0 when this token was already used (a double click) */
    public function grant(int $adminId, int $userId, string $ladder, int $points, string $reason, string $token): array
    {
        return DB::transaction(function () use ($adminId, $userId, $ladder, $points, $reason, $token) {
            $user = User::query()->lockForUpdate()->findOrFail($userId);
            $before = $this->levelOf($ladder, $this->currentExp($user, $ladder));

            $given = $this->awarder->award($userId, $ladder, self::source($ladder), $points, 'admin:' . $adminId . ':' . $token);
            if ($given <= 0) {
                return ['given' => 0, 'level_before' => $before, 'level_after' => $before];
            }

            $after = $this->levelOf($ladder, $this->currentExp(User::query()->findOrFail($userId), $ladder));
            DB::table('f_levels__exp_grants')->insert([
                'admin_id' => $adminId, 'user_id' => $userId, 'ladder' => $ladder, 'points' => $given,
                'level_before' => $before, 'level_after' => $after, 'reason' => $reason, 'grant_token' => $token, 'created_at' => now(),
            ]);

            return ['given' => $given, 'level_before' => $before, 'level_after' => $after];
        });
    }
}

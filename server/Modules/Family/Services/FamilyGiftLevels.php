<?php

namespace Modules\Family\Services;

use Modules\Family\Jobs\SendFamilyLevelUpNotification;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Modules\Family\Entities\Family;
use Modules\Family\Entities\FamilyLevel;
use Modules\Family\Entities\FamilyRank;

/**
 * What a gift does to the families: the receivers' families earn the gift's coins (total, and today's rank row), and a family
 * that crossed into a new level gets its level-up message. It lived in SendGiftService; the gifts now tell the families
 * (FeatureCalls 'family.gifts_received') and this class, the families' own, does the arithmetic.
 */
class FamilyGiftLevels
{
    /**
     * @param Collection $users the gift's receivers, families loaded or loadable
     */
    public function forReceivers(Collection $users, $totalCoinsPerUser): bool
    {
        $families = $users->pluck('family')->where('id', '!=', null);
        $familiesIds = $families->pluck('id')->toArray();
        if (count($familiesIds) == 0) {
            return false;
        }
        $repeatedData = $this->getDuplication($familiesIds);

        foreach ($repeatedData as $data) {
            $family = $families->where('id', $data['id'])->first();
            $this->updateFamilyModel($totalCoinsPerUser * $data['count'], $family);
        }

        return true;
    }

    public function updateFamilyModel($totalCoinsPerUser, Family $family): void
    {
        $familyId = $family->id;

        // Atomic increment instead of read-then-save: prevents lost updates when
        // several gifts hit the same family concurrently.
        Family::where('id', $familyId)->increment('total_diamond', $totalCoinsPerUser);
        $this->updateOrCreateFamilyRank($familyId, $totalCoinsPerUser);

        // Recompute level from the freshly incremented total.
        $newTotalDiamond = $family->total_diamond + $totalCoinsPerUser;
        $level =
            FamilyLevel::query()->where('exp', '<=', $newTotalDiamond)->orderByDesc('exp')->first();
        if ($level) {
            // the level is written in one conditional UPDATE: the gift that moves the family into a new level wins the row
            // (1 row changed) and is the only one that asks for the message; later gifts in the same level change nothing
            $moved = Family::query()->where('id', $familyId)->where('current_level_id', '!=', $level->id)->update(['current_level_id' => $level->id]);
            if ($moved > 0) {
                $family->current_level_id = $level->id;
                dispatch(new SendFamilyLevelUpNotification($familyId))->onQueue('notification_heavy');
            }
        }

        // Keep the in-memory model consistent for any caller relying on it.
        $family->total_diamond = $newTotalDiamond;
    }

    public function updateOrCreateFamilyRank(mixed $familyId, $totalCoinsPerUser, ?Carbon $day = null): void
    {
        if ($day == null) {
            $day = now();
        }
        // Atomic increment instead of read-then-save (avoids lost updates under
        // concurrent gifts to the same family on the same day).
        $affected = FamilyRank::query()->where('family_id', $familyId)
            ->where('day', $day->day)
            ->where('month', $day->month)
            ->where('year', $day->year)
            ->increment('coins', $totalCoinsPerUser);

        if ($affected === 0) {
            $this->createFamilyRank($familyId, $totalCoinsPerUser);
        }
    }

    public function createFamilyRank(mixed $familyId, $totalCoinsPerUser): void
    {
        FamilyRank::query()->create([
            'family_id' => $familyId,
            'day' => now()->day,
            'month' => now()->month,
            'year' => now()->year,
            'coins' => $totalCoinsPerUser,
        ]);
    }

    /**
     * @param array $familiesIds
     * @return array
     */
    public function getDuplication(array $familiesIds): array
    {
        $repeatedData = [];

        foreach ($familiesIds as $familiesId) {
            $isFound = false;
            foreach ($repeatedData as $index => $data) {
                if ($data['id'] == $familiesId) {
                    $isFound = true;
                    $repeatedData[$index]['count'] += 1;
                    break;
                }
            }

            if (! $isFound) {
                $repeatedData[] = ['id' => $familiesId, 'count' => 1];
            }
        }

        return $repeatedData;
    }
}

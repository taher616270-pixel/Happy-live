<?php

declare(strict_types=1);

namespace Modules\Gifts\Services;

use Modules\Ranking\Ports\ScoreHistory;
use App\Support\FeatureCalls;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * What the gifts feature tells the ranking about the past: SUM(giftPrice) of the gift ledger per member, the same value the live
 * RankingFeed calls of the send path add. giftPrice is already the send total (price x number), so the quantity is never counted again.
 * The wealth board leaves a lucky gift out (gifts.type 6, the same marker the send path uses): its giftPrice is the host's cut, not the
 * sender's spend, and the sender's lucky contribution (the turnover) is the lucky box's to report. Charm, the place owners and the agencies keep it.
 */
final class GiftsScoreHistory implements ScoreHistory
{
    /**
     * board section => the gift_logs column its member is. The sections of the places' owners are the ones the installed places declare
     * (`gift_place.<kind>`: ranking_section + ranking_column): the gifts name none of them.
     *
     * @return array<string, string>
     */
    private function columns(): array
    {
        $columns = ['wealth' => 'sender_id', 'charm' => 'receiver_id', 'agency' => 'agency_id'];
        foreach (array_keys(FeatureCalls::registered()) as $call) {
            if (! str_starts_with($call, 'gift_place.')) {
                continue;
            }
            $declared = FeatureCalls::call($call, null);
            if (is_array($declared) && ! empty($declared['ranking_section']) && ! empty($declared['ranking_column'])) {
                $columns[(string) $declared['ranking_section']] = (string) $declared['ranking_column'];
            }
        }

        return $columns;
    }

    public function sections(): array
    {
        return array_keys($this->columns());
    }

    public function scores(string $section, CarbonInterface $from, ?CarbonInterface $to, bool $fromExclusive = false): array
    {
        $column = $this->columns()[$section] ?? null;
        if ($column === null) {
            return [];
        }

        $query = DB::table('gift_logs')
            ->select($column . ' as member', DB::raw('SUM(giftPrice) as score'))
            ->whereNotNull($column)
            ->where($column, '!=', 0)
            ->where('created_at', $fromExclusive ? '>' : '>=', $from->format('Y-m-d H:i:s'));

        if ($to !== null) {
            $query->where('created_at', '<=', $to->format('Y-m-d H:i:s'));
        }

        if ($section === 'wealth') {
            $query->whereNotExists(function ($sub) {
                $sub->select(DB::raw(1))
                    ->from('gifts')
                    ->whereColumn('gifts.id', 'gift_logs.giftId')
                    ->where('gifts.type', 6);
            });
        }

        return $query->groupBy($column)->pluck('score', 'member')->map(fn ($s) => (float) $s)->all();
    }
}

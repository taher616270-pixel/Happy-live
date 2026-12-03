<?php

declare(strict_types=1);

namespace Modules\Events\Console;

use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Events\Support\SundayStart;

/**
 * ONE-TIME move of the weekly rounds onto the Sunday week (owner 11-27): the weekly star, the weekly CP and the PK rounds that are running end
 * on `--to` (a Sunday, 2026-11-29 by default; the week before it is a short one that ends Saturday night, its prizes are paid in full by the
 * ordinary winner commands the morning it ends), and the rounds prepared for later start on Sundays, one week after the other.
 * Nothing is deleted. `--dry` prints every change and writes nothing; `--apply` writes them (one transaction). Running it again changes nothing
 * more (a round that already ends on the target, and prepared rounds already on their Sundays, are left as they are), so it can be run again right
 * before the target day to catch a round a cron opened in between. Run by hand once per server, not a migration.
 */
class AlignSundayWeek extends Command
{
    protected $signature = 'events:align-sunday-week {--dry : print what would change, write nothing} {--apply : write the changes} {--to=2026-11-29 : the Sunday the running rounds end on}';

    protected $description = 'One-time: end the running weekly rounds on the Sunday 2026-11-29 and put the prepared ones on Sundays (--dry prints, --apply writes)';

    /** [label, table, the `type` of the rows in weekly_stars, or null for a table of one kind] */
    private const GROUPS = [
        ['weekly_star', 'weekly_stars', 'weekly_star'],
        ['weekly_cp', 'weekly_stars', 'weekly_cp'],
        ['pk', 'pk_events', null],
    ];

    public function handle(): int
    {
        $dry = (bool) $this->option('dry');
        $apply = (bool) $this->option('apply');
        if ($dry === $apply) {
            $this->error('Give exactly one of --dry and --apply.');

            return self::INVALID;
        }

        try {
            $target = Carbon::parse((string) $this->option('to'))->startOfDay();
        } catch (\Throwable) {
            $this->error('--to is not a date.');

            return self::INVALID;
        }
        if (! $target->isSunday()) {
            $this->error('--to must be a Sunday.');

            return self::INVALID;
        }

        $today = Carbon::today();
        $changes = [];
        foreach (self::GROUPS as [$label, $table, $type]) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            foreach ($this->plan($label, $table, $type, $target, $today) as $change) {
                $changes[] = $change;
            }
        }

        $this->table(['group', 'id', 'why', 'start', 'end'], array_map(fn (array $c) => [
            $c['group'], $c['id'], $c['why'],
            $c['start'][0] === $c['start'][1] ? $c['start'][0] : $c['start'][0] . ' -> ' . $c['start'][1],
            $c['end'][0] === $c['end'][1] ? $c['end'][0] : $c['end'][0] . ' -> ' . $c['end'][1],
        ], $changes));

        if ($changes === []) {
            $this->info('Nothing to change.');

            return self::SUCCESS;
        }
        if ($dry) {
            $this->info(count($changes) . ' round(s) would change. DRY: nothing was written.');

            return self::SUCCESS;
        }

        DB::transaction(function () use ($changes): void {
            foreach ($changes as $c) {
                // the query builder, not the model: the model works the end out of the start and the end here is the point
                DB::table($c['table'])->where('id', $c['id'])->update(['start_date' => $c['start'][1], 'end_date' => $c['end'][1], 'updated_at' => now()]);
            }
        });
        $this->info(count($changes) . ' round(s) changed.');

        return self::SUCCESS;
    }

    /** @return list<array{group: string, table: string, id: int, why: string, start: array{0: string, 1: string}, end: array{0: string, 1: string}}> */
    private function plan(string $label, string $table, ?string $type, Carbon $target, Carbon $today): array
    {
        $rows = DB::table($table)
            ->when($type !== null, fn ($q) => $q->where('type', $type))
            ->when(Schema::hasColumn($table, 'deleted_at'), fn ($q) => $q->whereNull('deleted_at'))
            ->orderBy('start_date')->orderBy('id')
            ->get(['id', 'start_date', 'end_date']);

        $changes = [];
        $prevEnd = $target->copy();
        $prepared = [];
        foreach ($rows as $row) {
            $start = Carbon::parse($row->start_date)->startOfDay();
            $end = Carbon::parse($row->end_date)->startOfDay();

            if ($start->lte($today) && $start->lt($target) && $end->gt($target)) {
                // a round that is running and would end after the target: it ends on the target (Saturday night)
                $changes[] = $this->change($label, $table, (int) $row->id, 'running: ends Saturday night', $start, $end, $start, $target);
            } elseif ($start->gt($today)) {
                $prepared[] = [(int) $row->id, $start, $end];
            }
        }

        foreach ($prepared as [$id, $start, $end]) {
            $newStart = SundayStart::onOrAfter($start);
            if ($newStart->lt($prevEnd)) {
                $newStart = $prevEnd->copy();
            }
            $newEnd = $newStart->copy()->addWeek();
            $prevEnd = $newEnd;
            if (! $newStart->equalTo($start) || ! $newEnd->equalTo($end)) {
                $changes[] = $this->change($label, $table, $id, 'prepared: on Sundays', $start, $end, $newStart, $newEnd);
            }
        }

        return $changes;
    }

    private function change(string $group, string $table, int $id, string $why, Carbon $oldStart, Carbon $oldEnd, Carbon $newStart, Carbon $newEnd): array
    {
        return [
            'group' => $group, 'table' => $table, 'id' => $id, 'why' => $why,
            'start' => [$oldStart->toDateString(), $newStart->toDateString()],
            'end' => [$oldEnd->toDateString(), $newEnd->toDateString()],
        ];
    }
}

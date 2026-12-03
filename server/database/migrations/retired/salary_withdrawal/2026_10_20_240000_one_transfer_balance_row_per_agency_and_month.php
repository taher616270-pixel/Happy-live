<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * agency_earning_transfers is one balance row per agency and month, but nothing said so: two first writes of a month, arriving at the
 * same instant, each saw "no row" and each made one. The sum of every column is the agency's balance, so a duplicate does not lose
 * money by itself, but the readers take the first row and the writers add to it.
 *
 * 1. Where a month already has several rows, they are folded into the oldest one: its earning_usd, cut_amount and pending_usd become
 *    the SUM of the group, the others are deleted. The sums of the three columns over the whole table are read before and after, and
 *    the migration refuses (and rolls back) if they differ by a cent. Before anything is folded, every row of a duplicated month (the
 *    one kept and the ones deleted) is copied, in the same transaction, to `<table>_dedupe_backup_20261020`; down() puts them back.
 * 2. UNIQUE (agency_id, month, year) is added, so the second insert is refused by the database and the writer's insertOrIgnore
 *    turns it into an update.
 *
 * Safe to run any number of times.
 */
return new class extends Migration {
    private const INDEX = 'agency_earning_transfers_agency_month_year_unique';

    private const BACKUP_SUFFIX = '_dedupe_backup_20261020';

    public function up(): void
    {
        $table = $this->table();

        if ($table === null || $this->hasIndex($table)) {
            return;
        }

        $backup = $table . self::BACKUP_SUFFIX;

        // a grouped column, not `*`: MySQL 8 (only_full_group_by) refuses the exists() over `*` with a GROUP BY and the install stops here
        $hasDuplicates = DB::table($table)->select('agency_id')->groupBy('agency_id', 'month', 'year')->havingRaw('COUNT(*) > 1')->exists();

        // DDL commits on MySQL, so the backup table is made before the transaction opens and only when there is something to keep.
        if ($hasDuplicates && ! Schema::hasTable($backup)) {
            DB::statement("CREATE TABLE `{$backup}` LIKE `{$table}`");
        }

        DB::transaction(function () use ($table, $backup): void {
            $before = $this->totals($table);

            $groups = DB::table($table)
                ->select('agency_id', 'month', 'year', DB::raw('MIN(id) as keep_id'), DB::raw('COUNT(*) as n'))
                ->groupBy('agency_id', 'month', 'year')
                ->havingRaw('COUNT(*) > 1')
                ->get();

            foreach ($groups as $g) {
                $same = DB::table($table)->where('agency_id', $g->agency_id)->where('month', $g->month)->where('year', $g->year);
                $ids = (clone $same)->pluck('id')->all();
                DB::table($backup)->whereIn('id', $ids)->delete();
                DB::statement("INSERT INTO `{$backup}` SELECT * FROM `{$table}` WHERE id IN (" . implode(',', array_fill(0, count($ids), '?')) . ')', $ids);
                $sum = (clone $same)->selectRaw('SUM(earning_usd) as earning_usd, SUM(cut_amount) as cut_amount, SUM(pending_usd) as pending_usd')->first();
                DB::table($table)->where('id', $g->keep_id)->update([
                    'earning_usd' => $sum->earning_usd,
                    'cut_amount' => $sum->cut_amount,
                    'pending_usd' => $sum->pending_usd,
                ]);
                (clone $same)->where('id', '<>', $g->keep_id)->delete();
            }

            if ($this->totals($table) !== $before) {
                throw new RuntimeException('folding the duplicate agency_earning_transfers rows changed a total; nothing was changed');
            }
        });

        Schema::table($table, function ($t) {
            $t->unique(['agency_id', 'month', 'year'], self::INDEX);
        });
    }

    public function down(): void
    {
        $table = $this->table();

        if ($table === null) {
            return;
        }

        if ($this->hasIndex($table)) {
            Schema::table($table, function ($t) {
                $t->dropUnique(self::INDEX);
            });
        }

        $backup = $table . self::BACKUP_SUFFIX;

        if (! Schema::hasTable($backup)) {
            return;
        }

        DB::transaction(function () use ($table, $backup): void {
            $before = $this->totals($table);

            $groups = DB::table($backup)
                ->select('agency_id', 'month', 'year', DB::raw('MIN(id) as keep_id'))
                ->groupBy('agency_id', 'month', 'year')
                ->get();

            foreach ($groups as $g) {
                $same = DB::table($backup)->where('agency_id', $g->agency_id)->where('month', $g->month)->where('year', $g->year);
                $rows = (clone $same)->orderBy('id')->get();
                $kept = $rows->firstWhere('id', $g->keep_id);
                $sum = (clone $same)->selectRaw('SUM(earning_usd) as e, SUM(cut_amount) as c, SUM(pending_usd) as p')->first();

                $restored = 0;
                foreach ($rows as $row) {
                    if ($row->id !== $kept->id) {
                        $restored += DB::table($table)->insertOrIgnore((array) $row);
                    }
                }

                if ($restored === 0) {
                    continue;
                }

                // The kept row went on taking writes after the fold: give back only what the fold added, not what came since.
                DB::update(
                    "UPDATE `{$table}` SET earning_usd = earning_usd - ? + ?, cut_amount = cut_amount - ? + ?, pending_usd = pending_usd - ? + ? WHERE id = ?",
                    [$sum->e, $kept->earning_usd, $sum->c, $kept->cut_amount, $sum->p, $kept->pending_usd, $kept->id]
                );
            }

            if ($this->totals($table) !== $before) {
                throw new RuntimeException('restoring the duplicate agency_earning_transfers rows changed a total; nothing was changed');
            }
        });
    }

    private function table(): ?string
    {
        foreach (['agency_earning_transfers', 'agency_transfer_salaries'] as $name) {
            if (Schema::hasTable($name)) {
                return $name;
            }
        }

        return null;
    }

    private function hasIndex(string $table): bool
    {
        return collect(DB::select("SHOW INDEX FROM `{$table}` WHERE Key_name = ?", [self::INDEX]))->isNotEmpty();
    }

    /** @return array{0:string,1:string,2:string} */
    private function totals(string $table): array
    {
        $r = DB::table($table)->selectRaw('SUM(earning_usd) as e, SUM(cut_amount) as c, SUM(pending_usd) as p')->first();

        return [number_format((float) $r->e, 2, '.', ''), number_format((float) $r->c, 2, '.', ''), number_format((float) $r->p, 2, '.', '')];
    }
};

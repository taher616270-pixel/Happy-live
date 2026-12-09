<?php

namespace Modules\AgencyApp\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * agencies.country_id has been NULL for every agency created through
 * /api/create-agency (Modules\AgencyApp\Services\Domain\AgencyService::create() never set
 * it) since before Modules\AgencyApp\Observers\AgencyObserver::backfillCountryFromOwner()
 * started filling it in on new rows. This command is the other half: it
 * repairs the historical rows the same way, from the same source.
 *
 * Source of truth: the agency follows its owner's country
 * (users.country_id), the same fallback Modules\AgencyApp\Http\Controllers\Admin\AgencyController's
 * own form already uses when the BD being assigned carries no country of its
 * own. A row is left untouched -- never guessed -- when that source cannot
 * resolve: no app_owner_id, no matching user, or a user whose own country_id
 * is NULL/0 (0 is "no country set", not a real country -- see users.country_id
 * default).
 *
 * Dry-run by default: prints the exact plan (agency id -> resolved country_id)
 * and a per-reason count of what it could not resolve, and writes nothing
 * unless --apply is given. Writes go through the query builder, not Eloquent
 * (DB::table()->update()), for the same reason AgencyObserver's fix does: the
 * Agency model also carries DefaultBdAssignmentTrait, whose creating()/
 * updating() listener treats a newly non-empty country_id as "this row is now
 * eligible for the default BD" and stamps bd_id. That used to be worse -- the
 * trait looked the BD up per country and threw NoDefaultBdException when it
 * found none, which it never could (fixed 2026-09-09) -- but the raw write
 * stays: this command is named after the one column it owes, and silently
 * assigning historical agencies to a BD is an ownership change, not a
 * backfill. Bd::becomeTheOnlyDefault() is where that sweep belongs, and it
 * already runs there.
 *
 * Never run against a client database -- deploying this
 * is the owner's call, not this command's.
 */
class BackfillAgencyCountryId extends Command
{
    protected $signature = 'agencies:backfill-country-id
        {--apply : Write the resolved country_id values. Without this flag, only the plan is printed.}
        {--chunk=200 : Rows read per chunk.}';

    protected $description = 'Backfill agencies.country_id from the owner\'s users.country_id for existing NULL rows.';

    public function handle(): int
    {
        $apply = (bool) $this->option('apply');
        $chunk = max(1, (int) $this->option('chunk'));

        $total = DB::table('agencies')->whereNull('country_id')->count();

        if ($total === 0) {
            $this->info('No agencies with a NULL country_id. Nothing to do.');
            return self::SUCCESS;
        }

        $this->info(($apply ? 'Applying' : 'Dry run (pass --apply to write)') . " -- {$total} agency row(s) currently carry a NULL country_id.");
        $this->newLine();

        $resolved = [];
        $skipped = [
            'no_owner'           => [],
            'owner_not_found'    => [],
            'owner_has_no_country' => [],
        ];

        DB::table('agencies')
            ->whereNull('country_id')
            ->orderBy('id')
            ->select(['id', 'app_owner_id'])
            ->chunkById($chunk, function ($rows) use (&$resolved, &$skipped) {
                $ownerIds = $rows->pluck('app_owner_id')->filter()->unique()->values();

                $ownerCountries = DB::table('users')
                    ->whereIn('id', $ownerIds)
                    ->pluck('country_id', 'id');

                foreach ($rows as $row) {
                    if (empty($row->app_owner_id)) {
                        $skipped['no_owner'][] = $row->id;
                        continue;
                    }

                    if (!$ownerCountries->has($row->app_owner_id)) {
                        $skipped['owner_not_found'][] = $row->id;
                        continue;
                    }

                    $ownerCountryId = $ownerCountries->get($row->app_owner_id);

                    if (empty($ownerCountryId)) {
                        $skipped['owner_has_no_country'][] = $row->id;
                        continue;
                    }

                    $resolved[$row->id] = (int) $ownerCountryId;
                }
            });

        if (!empty($resolved)) {
            $this->table(
                ['agency_id', 'resolved country_id'],
                collect($resolved)->map(fn ($countryId, $agencyId) => [$agencyId, $countryId])->values()->all()
            );
        }

        $this->newLine();
        $this->line('Resolved: ' . count($resolved) . ' / ' . $total);
        foreach ($skipped as $reason => $ids) {
            if (empty($ids)) {
                continue;
            }
            $this->warn("Refused ({$reason}): " . count($ids) . ' row(s) -- id(s): ' . implode(',', $ids));
        }

        if (empty($resolved)) {
            $this->warn('Nothing resolvable. No writes performed.');
            return self::SUCCESS;
        }

        if (!$apply) {
            $this->newLine();
            $this->info('Dry run only -- no rows were written. Re-run with --apply to write the plan above.');
            return self::SUCCESS;
        }

        $this->newLine();
        $written = 0;
        foreach (array_chunk($resolved, $chunk, true) as $batch) {
            foreach ($batch as $agencyId => $countryId) {
                // Raw query builder write -- see class docblock for why this must
                // never go through the Agency Eloquent model.
                $written += DB::table('agencies')->where('id', $agencyId)->update(['country_id' => $countryId]);
            }
        }

        $this->info("Applied: {$written} row(s) updated.");

        return self::SUCCESS;
    }
}

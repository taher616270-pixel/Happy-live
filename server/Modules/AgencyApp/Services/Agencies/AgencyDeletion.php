<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Services\Agencies;

use App\Models\User;
use App\Support\Account\AccountForfeitRefused;
use App\Support\Account\AccountForfeiters;
use App\Support\FeatureCalls;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Modules\AgencyApp\Entities\Agency;

/**
 * Deleting a host agency (owner 11-13: an agency may be deleted again). In one transaction, in this order:
 *  1. its members' and its owner's user rows locked, ordered by id, then its BD's row, then the agency row (read again: a member who joined
 *     or left, or a BD who changed, in between starts it over once, then refuses it), then its wallet row (the order a commission credit
 *     locks in: agency.credit_commission). Users, a BD, an agency is the order of the whole family: the salary pass this deletion runs for a
 *     member who moves writes the BD's line, which locks the BD;
 *  2. refused while a job of the wallet queue still waits, or the queue cannot be asked (it may credit this agency);
 *  3. its members (the owner is not one) move to the agency the admin picked - refused when it has members and none is picked, or the pick
 *     is not another live host agency;
 *  4. what it holds becomes the app's profit through the base's settlers (AccountForfeiters::run('agency'), AgencySettler for this feature):
 *     refused while dollars are held for a withdrawal or the wallet answers no wallet.record_forfeit; else the dollars its wallet can still
 *     pay and the coins it holds are written first, on the agency's own account, then cut from the wallet with its log line and set to 0,
 *     so nothing leaves without its line;
 *  5. the agency is deleted (soft): its observer takes the owner out, as it always did.
 * A refusal changes nothing and says why in the admin's words.
 */
final class AgencyDeletion
{
    public const QUEUE = 'wallet';

    /** what the database answers a NOWAIT lock it cannot grant: MySQL 8 (3572 ER_LOCK_NOWAIT), MariaDB (1205) */
    private const LOCK_NOT_GRANTED = [3572, 1205];

    /** @return array{moved: int, forfeited_usd: string} */
    public function delete(int $agencyId, ?int $targetAgencyId): array
    {
        // its people changed between the read and the locks: once more from the start (the locks are let go), then refused
        try {
            return $this->deleteOnce($agencyId, $targetAgencyId);
        } catch (AgencyPeopleChanged) {
            try {
                return $this->deleteOnce($agencyId, $targetAgencyId);
            } catch (AgencyPeopleChanged $again) {
                throw new AgencyDeletionRefused(__($again->isTheBd() ? 'agencyapp::dashboard.delete_agency_bd_changed' : 'agencyapp::dashboard.delete_agency_members_changed'));
            }
        }
    }

    /** @return array{moved: int, forfeited_usd: string} */
    private function deleteOnce(int $agencyId, ?int $targetAgencyId): array
    {
        // read before the transaction: its first plain read fixes its snapshot, and that has to come after the locks below (a pass the
        // locks wait for commits a wallet row this deletion then writes; an older snapshot would not see it and insert it again: 1062)
        $people = self::people($agencyId);
        $bdId = self::bdOf($agencyId);

        return DB::transaction(function () use ($agencyId, $targetAgencyId, $people, $bdId): array {
            // the users first, ordered by id, then the agency's BD, then the agency: the order of the whole family (the salary pass and the
            // confirm lock the user, then a BD, then the agency; a BD's deletion its app user, then the BD, then his agencies). Its members and
            // its owner are written here (they move, the owner is taken out); the BD is held because the salary pass this deletion runs for
            // each member who moves writes the BD's line (bd.record_host_earning locks the BD): taken after the agency, it met a BD's
            // deletion waiting for this agency the other way round (Adam 11-13, a deadlock)
            // one row at a time in id order, each by its id alone (no deleted_at of the model's scope): a lookup of one primary key locks
            // exactly that row, whatever the statistics. One statement for all of them (where id in) is the optimizer's choice: on a small
            // table it scans the whole primary key, hint or not, and locks every user it passes (the test server's 4 users all held, 11-14),
            // other agencies' people too; a server's statistics once took another index for it (John 11-13)
            foreach ($people as $id) {
                DB::table('users')->where('id', $id)->lockForUpdate()->value('id');
            }
            if ($bdId > 0) {
                DB::table('admin_users')->where('id', $bdId)->lockForUpdate()->value('id');
            }
            $agency = Agency::query()->whereKey($agencyId)->lockForUpdate()->first();
            // read again now the agency is held: a member who joined or left in between, or a BD who changed (his deletion moved the agency),
            // makes the locks wrong. Without waiting (a lock held elsewhere is a change too), so the agency is never held while a user is
            // waited for
            if ($agency !== null && (int) $agency->bd_id !== $bdId) {
                throw AgencyPeopleChanged::bd();
            }
            if ($agency !== null && self::peopleNow($agencyId) !== $people) {
                throw new AgencyPeopleChanged();
            }
            if ($agency === null) {
                throw new AgencyDeletionRefused(__('agencyapp::dashboard.delete_agency_not_found'));
            }
            // its wallet row is held now (the order a commission credit locks in); what it holds is judged and given up by the settler, after the move
            DB::table('agency_wallets')->where('agency_id', $agencyId)->lockForUpdate()->value('agency_id');
            if (self::walletJobsWaiting()) {
                throw new AgencyDeletionRefused(__('agencyapp::dashboard.delete_agency_wallet_busy'));
            }

            $members = AgencyMembersMove::count($agencyId);
            $moved = 0;
            if ($members > 0) {
                $target = $targetAgencyId === null || $targetAgencyId === $agencyId ? null
                    : Agency::query()->whereKey($targetAgencyId)->lockForUpdate()->first();
                if ($target === null) {
                    throw new AgencyDeletionRefused(__('agencyapp::dashboard.delete_agency_needs_a_target', ['count' => $members]));
                }
                $moved = AgencyMembersMove::moveAll($agencyId, (int) $target->id);
            }

            // what it holds becomes the app's profit, through the base's settlers (AgencySettler for this feature): one that refuses stops the deletion in the
            // admin's words, and nothing of it stays
            try {
                $done = app(AccountForfeiters::class)->run('agency', $agencyId);
            } catch (AccountForfeitRefused $refused) {
                throw new AgencyDeletionRefused($refused->getMessage(), 0, $refused);
            }
            $usd = '0.00';
            foreach ($done as $row) {
                if (($row['feature'] ?? null) === AgencySettler::FEATURE && ($row['kind'] ?? null) === 'agency_wallet') {
                    $usd = bcadd($usd, (string) $row['amount'], 2);
                }
            }

            $agency->delete();

            return ['moved' => $moved, 'forfeited_usd' => $usd];
        });
    }

    /**
     * A commission credited after the agency is gone (a job of the wallet queue that was already waiting): it becomes the app's profit with
     * its own line instead of landing in a wallet nobody can reach. The caller holds the agency's row (agency.credit_commission). Answers
     * whether it was written. The line's key is the credit's operation; a credit with none is keyed by what it is (the agency, its owner,
     * the amount and the line's source: type, related id, host), so a job delivered twice writes one line (Adam 11-13). The price of that key:
     * two credits with no operation that are the same in all of these are ONE profit line, the second taken as the first delivered again, the
     * same choice the BD's line makes (BdHostEarningRecorder, and shouldSkipInsert for a live BD). A credit that may truly come twice carries
     * its operation.
     */
    public static function forfeitLateCredit(int $agencyId, string $usd, ?string $operationId, string $type = '', mixed $relatedId = null, ?int $sourceUserId = null): bool
    {
        if (bccomp($usd, '0', 4) <= 0 || ! FeatureCalls::has('wallet.record_forfeit')) {
            return false;
        }
        // the owner is only part of what names the credit (the line sits on the agency's own account)
        $ownerId = (int) DB::table('agencies')->where('id', $agencyId)->value('app_owner_id');
        // 12 hex either way: the ledger's reason holds 64 characters
        $source = $operationId === null || $operationId === ''
            ? json_encode([$agencyId, $ownerId, bcadd($usd, '0', 4), $type, $relatedId === null ? null : (string) $relatedId, $sourceUserId])
            : 'op:' . $operationId;
        $late = substr(hash('sha256', (string) $source), 0, 12);
        $thing = 'agency_' . $agencyId . '_late_' . $late;

        // a late settling of the agency (the base opens it only while the agency is gone, AgencySettler::gone), through require: no answer is no line, and throws
        app(AccountForfeiters::class)->late(AgencySettler::FEATURE, 'agency', $agencyId, fn () => FeatureCalls::require(
            'wallet.record_forfeit', null, 'usd', $usd, 'account_deleted_' . $thing, AgencySettler::key($agencyId, $thing)
        ));

        return true;
    }

    /** @return list<int> its members and its owner, ordered */
    private static function people(int $agencyId): array
    {
        $ids = User::query()->where('agency_id', $agencyId)->pluck('id')->map(fn ($id) => (int) $id)->all();
        $owner = (int) (DB::table('agencies')->where('id', $agencyId)->value('app_owner_id') ?? 0);

        return self::ordered($owner > 0 ? [...$ids, $owner] : $ids);
    }

    /** the agency's BD as read before the transaction (0: none) */
    private static function bdOf(int $agencyId): int
    {
        return (int) (DB::table('agencies')->where('id', $agencyId)->value('bd_id') ?? 0);
    }

    /**
     * @return list<int> the same, read as it is now (a locking read: a plain one would see the transaction's first snapshot). A member's row
     *                   locked elsewhere is not waited for: it answers [-1], a change (the deletion starts over). Any other error of the
     *                   database is no change of its people and is thrown as it is
     */
    private static function peopleNow(int $agencyId): array
    {
        try {
            $ids = User::query()->where('agency_id', $agencyId)->lock('for update nowait')->pluck('id')->map(fn ($id) => (int) $id)->all();
        } catch (\Illuminate\Database\QueryException $e) {
            if (! in_array((int) ($e->errorInfo[1] ?? 0), self::LOCK_NOT_GRANTED, true)) {
                throw $e;
            }

            return [-1];
        }
        $owner = (int) (DB::table('agencies')->where('id', $agencyId)->value('app_owner_id') ?? 0);

        return self::ordered($owner > 0 ? [...$ids, $owner] : $ids);
    }

    /** @return list<int> */
    private static function ordered(array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        sort($ids);

        return $ids;
    }

    /** a job of the wallet queue still waits: it may credit the agency being deleted (a credit that lands after it is forfeited all the same) */
    private static function walletJobsWaiting(): bool
    {
        try {
            return Queue::size(self::QUEUE) > 0;
        } catch (\Throwable) {
            // a queue that cannot be asked is not a reason to delete blind: refuse
            return true;
        }
    }
}

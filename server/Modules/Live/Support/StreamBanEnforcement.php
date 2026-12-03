<?php

declare(strict_types=1);

namespace Modules\Live\Support;

use App\Domain\Services\BanEnforcer;
use App\Models\User;
use App\Support\BanHooks;
use App\Support\BanRestrictions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Live\Models\LiveStream;
use Modules\Live\Services\LiveStreamEngine;
use Modules\Live\Services\StreamLifecycle;

/**
 * What a ban does to the people inside a live broadcast, on the broadcast's own tables and its own engine keys (never the rooms'): an account /
 * device ban takes the user out of every stream he watches and closes the stream he hosts; "watching live streams" takes him out of the streams
 * he watches (his own stream is "starting a stream", which leaves a running one alone, like the rooms). A viewer is out because the engine bans him
 * from that stream (for the length of the ban; "remove participant" is no kick, he would walk back in) and out of `live_session_viewers`; the engine also remembers an account ban, so a token that is still valid cannot rejoin.
 */
final class StreamBanEnforcement
{
    public static function register(): void
    {
        BanHooks::register('live', 'full_ban', function (BanEnforcer $enforcer, User $user, ?array $ban = null): void {
            self::engineBan($enforcer, $user, $ban);
            (new self())->removeFromStreams($enforcer, $user, true, self::until($ban), StreamBanLedger::ACCOUNT);
        });
        BanHooks::register('live', 'full_ban_sweep', function (BanEnforcer $enforcer, User $user, ?array $ban = null): void {
            self::engineBan($enforcer, $user, $ban);
            (new self())->removeFromStreams($enforcer, $user, true, self::until($ban), StreamBanLedger::ACCOUNT);
        });
        // "watching live streams": out of the streams he watches and banned from each of them at the engine (a token he still holds cannot rejoin it): per stream, never an
        // account-wide engine ban (that would refuse him his own stream too); the sweep sends it again, lifting puts back only what the host holds
        BanRestrictions::enforce('live', StreamBans::ENTER_STREAMS, [
            'sweep' => fn (BanEnforcer $enforcer, User $user, ?array $ban) => (new self())->removeFromStreams($enforcer, $user, false, self::until($ban), StreamBanLedger::PANEL),
            'lifted' => fn (BanEnforcer $enforcer, User $user) => self::liftPanelBans($enforcer, $user),
        ]);
        BanHooks::register('live', 'panel_ban_applied', fn (User $user, array $ctx): array => (new self())->afterPanelBan($user, $ctx));
    }

    /**
     * The hook of the account's lift, registered once every provider has booted so that it runs AFTER the other features' own `account_lifted`
     * (the rooms' sends the same account-wide engine unban, which clears every ban row of the identity): what this one puts back is put back last.
     * Why here and not in `BanHooks`: the hooks run in registration order, and the base must not know which feature puts something back; this feature
     * owns what it re-sends, so it takes its place at the end of the line itself. Whoever registers after the boot (none does today) would run after it.
     */
    public static function registerAccountLift(): void
    {
        BanHooks::register('live', 'account_lifted', fn (BanEnforcer $enforcer, User $user) => self::liftAccountBan($enforcer, $user));
    }

    /** The panel's ban, right after it was committed: out of every stream he watches when "watching live streams" is in it. Answers the warnings. */
    public function afterPanelBan(User $user, array $ctx): array
    {
        if (! in_array(StreamBans::ENTER_STREAMS, (array) ($ctx['restrictions'] ?? []), true)) {
            return [];
        }

        return $this->removeViewer($user, isset($ctx['expires_at']) ? Carbon::parse($ctx['expires_at']) : null);
    }

    /** @return list<string> the warnings of the streams he could not be taken out of right now */
    public function removeViewer(User $user, ?Carbon $until): array
    {
        $warnings = [];
        foreach ($this->watching($user) as $streamId) {
            try {
                $this->evict($streamId, $user, $until, StreamBanLedger::PANEL);
            } catch (\Throwable $e) {
                Log::warning('ban: removing the user from a live stream failed', ['user_id' => $user->id, 'stream_id' => $streamId, 'error' => $e->getMessage()]);
                $warnings[] = __('Could not remove the user from live stream :room right now. The ban is in force: they are refused the next time they join a stream.', ['room' => $streamId]);
            }
        }

        return $warnings;
    }

    /** Out of every stream he watches and, for an account ban, his own stream closed. A step that fails is counted by the enforcer (the sweep retries it). */
    public function removeFromStreams(BanEnforcer $enforcer, User $user, bool $closeOwn, ?Carbon $until, string $source = StreamBanLedger::HOST): void
    {
        foreach ($this->watching($user) as $streamId) {
            $enforcer->step('live evict', $user, fn () => $this->evict($streamId, $user, $until, $source));
        }
        if ($closeOwn) {
            LiveStream::query()->where('owner_id', $user->id)->where('is_live', true)->get()
                ->each(fn (LiveStream $stream) => $enforcer->step('live close own stream', $user, fn () => $this->close($stream)));
        }
    }

    /** @return list<int> the streams he is counted a viewer of (his own is not one) */
    private function watching(User $user): array
    {
        return DB::table('live_session_viewers')->where('user_id', $user->id)->pluck('room_id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * Out of one stream and not back in: the engine bans him from that stream (for the length of the ban, or until somebody lifts it) and that puts him out;
     * "Remove participant" is no kick, he would walk back in. The row stays until the engine confirms, so the sweep finds him again.
     * The strongest ban wins: when the engine already holds him at least as long (a ban, a longer kick), the shorter one is only noted, never sent over it.
     */
    public function evict(int $streamId, User $user, ?Carbon $until, string $source = StreamBanLedger::HOST): void
    {
        $engine = app(LiveStreamEngine::class);
        if ($engine->isConfigured()) {
            StreamBanLedger::exclusive($streamId, (int) $user->id, function () use ($engine, $streamId, $user, $until, $source): void {
                // the row is written BEFORE the engine is asked: a lift of another ban of this pair that comes in the middle (a lift of the account
                // clears every ban of the identity) finds this one and puts it back; the engine refusing it takes the row away again
                $held = StreamBanLedger::isHeld($streamId, (int) $user->id, $until);
                $before = StreamBanLedger::record($streamId, (int) $user->id, $source, $until);
                if ($held) {
                    return;
                }
                $outcome = null;
                $engine->banUser((string) $user->id, (string) $streamId, null, self::secondsUntil($until), $outcome);
                if (! ($outcome['delivered'] ?? false)) {
                    StreamBanLedger::restore($streamId, (int) $user->id, $source, $before);
                    throw new \RuntimeException('engine ban not delivered: ' . ($outcome['reason'] ?? 'unknown') . ' ' . ($outcome['status'] ?? ''));
                }
            });
        }
        DB::table('live_session_viewers')->where('room_id', $streamId)->where('user_id', $user->id)->delete();
    }

    private static function secondsUntil(?Carbon $until): ?int
    {
        return $until === null ? null : max(1, $until->timestamp - now()->timestamp);
    }

    private static function until(?array $ban): ?Carbon
    {
        return ($ban['expires_at_iso'] ?? null) === null ? null : Carbon::parse($ban['expires_at_iso']);
    }

    private function close(LiveStream $stream): void
    {
        $engine = app(LiveStreamEngine::class);
        if ($engine->isConfigured()) {
            $outcome = null;
            $engine->closeRoom((string) $stream->id, $outcome);
            if (! ($outcome['delivered'] ?? false) && ($outcome['status'] ?? null) !== 404) {
                // the engine did not close it: it stays a running stream in the table (the sweep finds it again) but leaves the on-air lists now
                app(StreamLifecycle::class)->setBroadcasting($stream, false);
                throw new \RuntimeException('engine close not delivered: ' . ($outcome['reason'] ?? 'unknown') . ' ' . ($outcome['status'] ?? ''));
            }
        }
        app(StreamLifecycle::class)->end($stream);
    }

    /** The account ban is over: the engine forgets the account-wide ban (its DELETE without a room clears every ban row of the identity, the host's too), then the bans of the hosts and of the panel that still run are put back. */
    private static function liftAccountBan(BanEnforcer $enforcer, User $user): void
    {
        $engine = app(LiveStreamEngine::class);
        if (! $engine->isConfigured() || $enforcer->activeBan($user, 'normal') || $enforcer->activeBan($user, 'device')) {
            return;
        }
        $enforcer->step('live engine unban', $user, function () use ($engine, $enforcer, $user) {
            $outcome = null;
            $engine->unbanUser((string) $user->id, null, $outcome);
            $enforcer->assertDelivered($outcome, 'live engine unban');
            StreamBanLedger::forgetAccount((int) $user->id);
            // no lock here: the lift above clears every ban of the identity, so what is put back is read from the ledger, where a ban on its way (written before the engine is asked) already is
            foreach (collect(StreamBanLedger::runningOfUser((int) $user->id))->pluck('stream_id')->unique() as $streamId) {
                $outcome = null;
                if (StreamBanLedger::reapply($engine, (int) $streamId, (int) $user->id, $outcome)) {
                    $enforcer->assertDelivered($outcome, 'live engine reban');
                }
            }
        });
    }

    /** "Watching live streams" is lifted: the engine forgets the bans the panel put on him stream by stream, and only those (a ban the host holds is put back). */
    private static function liftPanelBans(BanEnforcer $enforcer, User $user): void
    {
        $engine = app(LiveStreamEngine::class);
        if (! $engine->isConfigured()) {
            return;
        }
        foreach (StreamBanLedger::ofSource((int) $user->id, StreamBanLedger::PANEL) as $row) {
            $enforcer->step('live engine unban stream', $user, function () use ($engine, $enforcer, $user, $row) {
                // under the lock of the pair: a ban of the host that is on its way to the engine is recorded, and put back below, or not yet begun
                StreamBanLedger::exclusive((int) $row->stream_id, (int) $user->id, function () use ($engine, $enforcer, $user, $row): void {
                    $outcome = null;
                    $engine->unbanUser((string) $user->id, (string) $row->stream_id, $outcome);
                    $enforcer->assertDelivered($outcome, 'live engine unban');
                    StreamBanLedger::forget((int) $row->stream_id, (int) $user->id, StreamBanLedger::PANEL);
                    $outcome = null;
                    if (StreamBanLedger::reapply($engine, (int) $row->stream_id, (int) $user->id, $outcome)) {
                        $enforcer->assertDelivered($outcome, 'live engine reban');
                    }
                });
            });
        }
    }

    /** The engine remembers the account ban (its own keys): a still-valid engine token cannot rejoin. Idempotent. */
    private static function engineBan(BanEnforcer $enforcer, User $user, ?array $ban): void
    {
        $engine = app(LiveStreamEngine::class);
        if (! $engine->isConfigured()) {
            return;
        }
        $enforcer->step('live engine ban', $user, function () use ($engine, $enforcer, $user, $ban) {
            $seconds = self::secondsUntil(self::until($ban));
            $outcome = null;
            $engine->banUser((string) $user->id, null, null, $seconds, $outcome);
            $enforcer->assertDelivered($outcome, 'live engine ban');
        });
    }
}

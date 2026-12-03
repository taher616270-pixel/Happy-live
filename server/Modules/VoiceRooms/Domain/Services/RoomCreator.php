<?php

namespace Modules\VoiceRooms\Domain\Services;

use App\Helpers\Common;
use App\Helpers\WebPHelper;
use App\Models\Config;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\VoiceRooms\Domain\Repositories\RoomRepository;
use Modules\VoiceRooms\Entities\Room;
use Modules\VoiceRooms\Entities\RoomCategory;

/**
 * Creating a room, and the coin charges that come with it (the paid room and the paid private comment). Money: every charge goes through the wallet.
 */
class RoomCreator
{
    public function __construct(
        private readonly RoomRepository $repository,
        private readonly RoomModeSwitcher $modes,
    ) {}

    /**
     * @throws \Exception
     */
    public function create($request, $user, string $type)
    {
        $requestedMode = $request->mode;

        // Reject a blocked mode (Cinema while youtube_status is off) BEFORE the
        // paid-room charge and the room insert, so a rejected create leaves no
        // orphan row and no debited coins.
        if (!is_null($requestedMode) && \Modules\VoiceRooms\Services\RoomModeService::isBlocked($requestedMode)) {
            throw new \Exception(__('this feature stopped'));
        }

        // Same category check rooms/{owner}/edit makes, and before the charge:
        // a room_type that is not an enabled RoomCategory was stored as-is, and
        // the room dropped out of every category filter.
        if ($request->room_type && !RoomCategory::query()->where('id', $request->room_type)->where('enable', 1)->exists()) {
            throw new \Exception('type not found');
        }

        // Allowlist, not $request->all(): Room is $guarded = [], so every column
        // a client named was written - measured, is_top, pin, hot, level, exp,
        // room_admin, target_lifetime_diamonds and more landed on create. These
        // are the fields the app sends (home remote data source, createRoom);
        // room_cover is settled below. numid comes from RoomController::store.
        $data = array_merge(
            $request->only(['room_name', 'room_type', 'room_pass']),
            $request->has('room_description') ? ['room_description' => $request->room_description] : [],
            [
                'uid'   => $user->id,
                'numid' => $request->numid,
                'type'  => $type,
                'is_live' => false,
                // RoomObserver::creating overrides this for audio rooms. A
                // requested audio mode is applied after the insert by
                // changeModeCreateRoom().
                'mode'  => \Modules\VoiceRooms\Services\RoomModeService::defaultMode(),
            ]
        );
        $paidRoom = Config::where('name', 'paid_room')->first();

        // Everything that can REFUSE the create is settled before a single coin
        // moves. Both of these used to throw AFTER the charge and after the room
        // row was inserted, and RoomController::store answers the throw with a
        // clean 400 - so the buyer read "failed", was down the price of a room,
        // and had an invisible room row that made every retry answer "you
        // already have a room of type audio". The charge was unrecoverable and
        // nothing anywhere recorded it.
        //
        // validateMedia() only reads the file content; it writes nothing, so
        // hoisting it costs nothing and closes the cheapest way to trigger the
        // bug - upload a .png that is really a .gif.
        $coverFile = null;
        if ($request->hasFile('room_cover')) {
            $validation = Common::validateMedia($request->file('room_cover'), 'room');
            if (!$validation['valid']) {
                throw new \Exception($validation['error']);
            }
            $coverFile = $request->file('room_cover');
        }

        // One transaction: the charge and the room it pays for.
        //
        // LOCK ORDER: the owner users row FIRST (the charge), then rooms. users
        // first, the same direction every other money transaction in this
        // codebase takes it, so a paid room create can never sit across from a
        // gift send holding the two the other way round. attempts: 3 is the
        // retry the room gift path already uses for the deadlock that ordering
        // alone cannot rule out.
        //
        // Nothing that talks to the disk, the queue or the stream server is in
        // here - see below.
        $room = DB::transaction(function () use ($request, $user, $type, $data, $paidRoom, $coverFile) {
            // The owner row is locked before anything is read, so a second
            // create racing this one waits here and then sees the room this one
            // made. RoomController::store looks for an existing room outside any
            // lock; two parallel requests both passed it and both paid.
            DB::table('users')->where('id', $user->id)->lockForUpdate()->value('id');
            if ($this->repository->findRoomUserByType($user->id, $type)) {
                throw new \Exception("You already have a room of type {$type}");
            }

            // $type, never $request->type: an omitted type IS an audio room
            // (RoomController::store), and charging on the literal string gave
            // the room away to any request that left it out.
            if ($paidRoom && $paidRoom->value && $type === 'audio') {
                $paidRoomAmount = Config::where('name', 'paid_room_amount')->first();

                $this->chargeCreateRoom($user, (int) $paidRoomAmount->value, __('you do not have enough coins for creating a room'));
            }

            $room = $this->repository->create($data);

            // Only the non-file case can be settled in here; a real upload needs
            // $room->id, which does not exist until the insert above.
            if (!$coverFile) {
                $room->room_cover = $request->room_cover ?: null;
            }

            $this->repository->updateRoomUser($room);

            return $room;
        }, attempts: 3);

        // if ($request->hasFile('room_cover')) {
        //     $room->room_cover = WebPHelper::uploadWebp(
        //         $request->file('room_cover'),
        //         'rooms',
        //         'room_cover',
        //         async: true  // Convert to WebP asynchronously
        //     );

        // } 

       

        // Everything from here down is AFTER the commit, and every line of it is
        // a reason the transaction above stops where it does. uploadOptimized()
        // writes the file to disk and queues an OptimizeMediaJob; the letter
        // cover renders a PNG with GD and writes it; changeModeCreateRoom()
        // dispatches a PushStreamDataJob to the stream server. None of them can
        // be rolled back, all three are slow, and two of them put a job on a
        // queue that a worker can pick up before a commit that has not happened
        // yet. They have no business holding the owner users row.
        //
        // The cover was already validated above, so the only failures left here
        // are a full disk or a queue that is down. Those now cost a room its
        // picture - the letter cover below catches that - instead of costing the
        // owner the price of the room.
        if ($coverFile) {
            $room->room_cover = \App\Services\Media\MediaFileService::uploadOptimized(
                'rooms',
                $coverFile,
                'room',
                Room::class,
                $room->id,
                'room_cover'
            );
        }

        // Server-side letter cover: never leave a room/live without a real image.
        if (empty($room->room_cover)) {
            $generated = app(\App\Services\LetterAvatarService::class)
                ->generate('rooms', $room->room_name, $room->id);
            if ($generated) {
                $room->room_cover = $generated;
            }
        }

        if (!is_null($requestedMode)) {
            $this->modes->changeModeCreateRoom($request, $requestedMode, $room);
        }

        $this->repository->updateRoomUser($room);
        return $room;
    }

    /**
     * Take coins from a user in a single conditional statement.
     *
     * `users.coin_balance` has around twenty writers and most of them hold no lock, so an
     * absolute write - read the balance, subtract in PHP, save the result - is
     * only correct while it happens to be the last one to commit. The delta is
     * computed by the database here instead, off whatever the row actually
     * holds, and the balance gate rides in the WHERE clause: the affected-row
     * count IS the check, so there is no window between testing the balance and
     * spending it and no ordering that can drive the column below zero.
     *
     * A raw statement fires no model events, so the cache invalidation the
     * `updated` hook performed is re-created explicitly. `new_gift` is not:
     * the `updating` hook only raises it when coin_balance goes up, and this only takes.
     */
    /**
     * The price of a paid room, taken through the wallet under this feature's own reason (wallet 1.14: `create-room`, ledger type `create_room`).
     * A short balance throws the refusal, as before; the wallet does the debit and the ledger line in one transaction.
     */
    private function chargeCreateRoom(User $user, int $amount, string $refusal): void
    {
        if ($amount < 1) {
            return;
        }

        $result = \App\Support\FeatureCalls::call('wallet.charge_coins', false, $user, $amount, 'create-room', 'create-room:' . $user->id . ':' . \Illuminate\Support\Str::uuid());
        if ($result === false) {
            throw new \RuntimeException('creating a paid room needs the wallet');
        }
        if ($result === null) {
            throw new \Exception($refusal);
        }

        $user->coin_balance = $result['balance'];
        $user->syncOriginalAttribute('coin_balance');
    }
}

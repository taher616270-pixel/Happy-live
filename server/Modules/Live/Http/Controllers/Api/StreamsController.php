<?php

declare(strict_types=1);

namespace Modules\Live\Http\Controllers\Api;

use App\Helpers\Common;
use App\Http\Controllers\Controller;
use App\Services\BanGuard;
use App\Support\DeviceIds;
use App\Support\IdentityAttributes;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Live\Http\Resources\StreamResource;
use Modules\Live\Models\LiveStream;
use Modules\Live\Models\LiveStreamAdmin;
use Modules\Live\Models\LiveStreamSeat;
use Modules\Live\Services\LiveIdentitySink;
use Modules\Live\Services\LiveStreamEngine;
use Modules\Live\Services\StreamLifecycle;
use Modules\Live\Services\StreamQuery;
use Modules\Live\Support\ClientIp;
use Modules\Live\Support\StreamBans;

/**
 * The live API: GET live/streams (on air), POST live/streams (the host opens his stream), POST live/streams/{stream_id}/enter (a viewer
 * comes in), POST live/streams/{stream_id}/token (the engine token) and POST live/streams/end (the host ends it). Keyed by `stream_id`,
 * on the feature's own table; nothing here reads or writes `rooms`.
 */
class StreamsController extends Controller
{
    private const REFUSAL_USER_BANNED = 'user_banned';

    public function index(Request $request, StreamQuery $streams)
    {
        return Common::apiResponse(true, '', StreamResource::collection($streams->onAir($request)), 200);
    }

    /**
     * What the broadcast page is told to draw: `show_voice_rooms` is the panel's switch for listing the live voice rooms beside the streams.
     * It is false on its own while the voice rooms are not there, so a page never asks for a list nobody serves.
     */
    public function options()
    {
        $on = \Modules\Live\Services\LiveStreamSettings::showVoiceRooms() && \App\Services\AppFeatureService::isEnable('voice_rooms');

        return Common::apiResponse(true, '', ['show_voice_rooms' => $on], 200);
    }

    /** The countries that have a stream on air now, with how many (`[{country_id, streams}]`): the home's "Global" list. */
    public function countries(StreamQuery $streams)
    {
        return Common::apiResponse(true, '', $streams->countriesOnAir(), 200);
    }

    /**
     * The friends of the reader who are on air now, with their stream: the ids come from the base's social graph (SocialGraph::friendsOf), the
     * filter is this feature's own table. A friend whose stream is not on air is not listed.
     */
    public function friends(Request $request, StreamQuery $streams)
    {
        return Common::apiResponse(true, '', StreamResource::collection($streams->friendsOnAir($request)), 200);
    }

    /** The streams on air of the people the reader follows (empty until the social graph offers the follows). */
    public function followed(Request $request, StreamQuery $streams)
    {
        return Common::apiResponse(true, '', StreamResource::collection($streams->followedOnAir($request)), 200);
    }

    /**
     * The host opens (or re-opens) his stream. A host has one stream: the same row, hence the same id the engine knows it by, serves every
     * broadcast of his. It is on air only once the engine says his video is published.
     */
    public function start(Request $request, BanGuard $bans)
    {
        $data = $request->validate([
            'title' => ['nullable', 'string', 'max:100'],
            'intro' => ['nullable', 'string', 'max:500'],
            'cover' => ['nullable', 'file', 'image', 'max:5120'],
        ]);
        $user = $request->user();

        if ($ban = $bans->restriction($user, StreamBans::OPEN_STREAM)) {
            return $bans->restrictionRefusal($ban);
        }

        $cover = null;
        if ($request->hasFile('cover')) {
            $verdict = Common::validateMedia($request->file('cover'), 'room');
            if (! $verdict['valid']) {
                return Common::apiResponse(false, $verdict['error'], null, 422);
            }
            $cover = self::uploadWebp($request->file('cover'), 'streams', 'room_cover') ?: null;
        }

        $stream = DB::transaction(function () use ($user, $data, $cover) {
            // the host row first, so two parallel opens wait here and the second sees the stream the first made
            DB::table('users')->where('id', $user->id)->lockForUpdate()->value('id');

            $stream = LiveStream::query()->where('owner_id', $user->id)->latest('id')->first() ?? new LiveStream(['owner_id' => $user->id, 'numid' => $this->numid()]);
            $stream->fill([
                'title' => $data['title'] ?? ($stream->title !== '' && $stream->title !== null ? $stream->title : (string) $user->name),
                'intro' => $data['intro'] ?? $stream->intro,
                'cover' => $cover ?? $stream->cover ?? (\App\Support\Avatar::of($user) ?: null),
                'status' => 1,
                'is_live' => true,
                'is_broadcasting' => false,
                'live_viewers_total' => 0,
            ])->save();

            return $stream;
        }, attempts: 3);

        return Common::apiResponse(true, '', new StreamResource($stream->load('owner')), 200);
    }

    /** The owner edits his stream's title, intro and cover (only what he sends changes); a closed stream can be edited too. */
    public function update(Request $request, int $streamId)
    {
        $data = $request->validate([
            'title' => ['sometimes', 'filled', 'string', 'max:100'],
            'intro' => ['sometimes', 'nullable', 'string', 'max:500'],
            'cover' => ['sometimes', 'file', 'image', 'max:5120'],
            'chat_tabs_enabled' => ['sometimes', 'boolean'],
        ]);

        $stream = LiveStream::query()->find($streamId);
        if ($stream === null) {
            return Common::apiResponse(false, __('Stream not found.'), null, 404);
        }
        if ((int) $stream->owner_id !== (int) $request->user()->id) {
            return Common::apiResponse(false, __('you do not have permission'), null, 403);
        }

        if ($request->hasFile('cover')) {
            $verdict = Common::validateMedia($request->file('cover'), 'room');
            if (! $verdict['valid']) {
                return Common::apiResponse(false, $verdict['error'], null, 422);
            }
            $stream->cover = self::uploadWebp($request->file('cover'), 'streams', 'room_cover') ?: $stream->cover;
        }
        if (array_key_exists('title', $data)) {
            $stream->title = $data['title'];
        }
        if (array_key_exists('intro', $data)) {
            $stream->intro = $data['intro'];
        }
        if (array_key_exists('chat_tabs_enabled', $data)) {
            $stream->chat_tabs_enabled = (bool) $data['chat_tabs_enabled'];
        }
        $stream->save();

        return Common::apiResponse(true, '', new StreamResource($stream->load('owner')), 200);
    }

    /** A viewer comes in: counted once per broadcast (the host is not a viewer of his own). */
    public function enter(Request $request, int $streamId, BanGuard $bans, StreamLifecycle $lifecycle)
    {
        $stream = LiveStream::query()->with('owner')->find($streamId);
        if ($stream === null) {
            return Common::apiResponse(false, __('Stream not found.'), null, 404);
        }
        if (! $stream->is_live || (int) $stream->status !== 1) {
            return Common::apiResponse(false, __('The stream is closed.'), null, 422);
        }

        $user = $request->user();
        if ($ban = StreamBans::entryRestriction($bans, $user, $stream)) {
            return $bans->restrictionRefusal($ban);
        }

        $lifecycle->viewerEntered($stream, (int) $user->id);

        $stream->refresh()->load('owner');
        $admins = LiveStreamAdmin::query()->where('stream_id', $stream->id)->orderBy('id')->get(['user_id', 'permissions']);

        return Common::apiResponse(true, '', array_merge((new StreamResource($stream))->resolve($request), [
            'taps_total' => LiveTapsController::total($stream->id),
            'admins' => $admins->pluck('user_id')->values()->all(),
            'admin_permissions' => $admins->mapWithKeys(fn ($a) => [(string) $a->user_id => $a->permissions])->all(),
            'session_diamonds' => (int) ($stream->diamonds ?? 0),
            'chat_tabs_enabled' => (bool) $stream->chat_tabs_enabled,
            'owner' => $this->ownerCard($stream->owner),
            'microphones' => LiveStreamSeat::query()->where('stream_id', $stream->id)->orderBy('position')
                ->get(['position', 'user_id', 'status'])
                ->map(fn ($s) => ['position' => (int) $s->position, 'user_id' => $s->user_id === null ? 0 : (int) $s->user_id, 'status' => (string) $s->status])
                ->all(),
        ], \App\Support\UserPayload::extras(null, 'live.stream.extras', $stream, ['viewer' => $user])), 200);
    }

    /** The engine token for this stream: the host joins as host, anyone else as audience. */
    public function token(Request $request, int $streamId, BanGuard $bans, LiveStreamEngine $engine)
    {
        $stream = LiveStream::query()->find($streamId);
        if ($stream === null || ! $stream->is_live) {
            return Common::apiResponse(false, __('Stream not found.'), null, 404);
        }

        $user = $request->user();
        if ($ban = StreamBans::entryRestriction($bans, $user, $stream)) {
            return $bans->restrictionRefusal($ban);
        }

        $creds = $engine->streamData();
        if (empty($creds['app_id']) || empty($creds['server_secret'])) {
            return Common::apiResponse(false, 'The live engine is not configured yet. Set its credentials in the admin settings before going live.', null, 503);
        }

        $extra = ['type' => 'live_stream', 'room_owner_id' => (string) $stream->owner_id] + $request->only(['os', 'device_model', 'os_version', 'app_version']);

        // the engine keeps one session per (project, identity) by device; the id comes from the header the app sends on every request,
        // never from the body (a cross-device claim kicks the old session)
        $deviceId = trim((string) $request->header('X-Device-Token'));
        if (DeviceIds::isReal($deviceId) && mb_strlen($deviceId) <= DeviceIds::MAX_LENGTH) {
            $extra['device_id'] = $deviceId;
        } else {
            Log::error('Live token minted with no usable device id', ['user_id' => $user->id, 'header_present' => $request->hasHeader('X-Device-Token')]);
        }
        if (($ip = ClientIp::public($request)) !== null) {
            $extra['client_ip'] = $ip;
        }

        // what the user shows beside his name (levels, badges, frame...), through the base's one reader; [] while the broadcast's send switch is off
        if (($attributes = IdentityAttributes::forToken((int) $user->id, new LiveIdentitySink())) !== []) {
            $extra['attributes'] = $attributes;
        }

        $role = (int) $stream->owner_id === (int) $user->id ? 'host' : 'audience';
        $outcome = null;
        $result = $engine->generateStreamToken((string) $user->id, (string) $stream->id, $user->name, $role, null, $extra, $outcome);

        // the engine refuses the whole token over a bad attribute (its refusal names the param `attributes`): the token matters more than the attributes, so it is asked for again without them
        if (isset($extra['attributes']) && ($outcome['status'] ?? null) === 422 && is_array($result) && ($result['param'] ?? null) === 'attributes') {
            Log::error('Live token refused over the identity attributes, minted again without them', ['user_id' => $user->id, 'code' => $result['code'] ?? null]);
            unset($extra['attributes']);
            $outcome = null;
            $result = $engine->generateStreamToken((string) $user->id, (string) $stream->id, $user->name, $role, null, $extra, $outcome);
        }

        if (! $result || ($outcome['delivered'] ?? false) !== true) {
            if (($outcome['status'] ?? null) === 403 && is_array($result) && ($result['code'] ?? null) === self::REFUSAL_USER_BANNED) {
                return Common::apiResponse(false, 'You have been banned from this stream', ['code' => self::REFUSAL_USER_BANNED], 403);
            }

            // the answer the engine gave (its status and error code) is what tells a refusal from an outage: without it every failure here read the same
            Log::error('Live token not minted', ['user_id' => $user->id, 'stream_id' => $stream->id, 'role' => $role, 'status' => $outcome['status'] ?? null, 'reason' => $outcome['reason'] ?? null, 'code' => is_array($result) && is_string($result['code'] ?? null) ? mb_substr($result['code'], 0, 64) : null]);

            return Common::apiResponse(false, 'Failed to generate token', null, 500);
        }

        return Common::apiResponse(true, 'Success', $result);
    }

    /** The host ends his own broadcast: it leaves the lists at once instead of waiting for the engine's webhook. */
    public function end(Request $request, StreamLifecycle $lifecycle)
    {
        $stream = LiveStream::query()->where('owner_id', $request->user()->id)->where('is_live', true)->latest('id')->first();
        if ($stream === null) {
            return Common::apiResponse(false, __('Stream not found.'), null, 404);
        }

        $lifecycle->end($stream);

        return Common::apiResponse(true, '', null, 200);
    }

    /** The host as the viewer's screen draws him: the id he shows (a feature's special id and style come in through UserIdFields), his VIP badge. */
    private function ownerCard(?\App\Models\User $owner): array
    {
        if ($owner === null) {
            return [];
        }

        return [
            'id' => (int) $owner->id,
            'name' => (string) $owner->name,
            'avatar' => (string) (\App\Support\Avatar::of($owner) ?? ''),
            ...\App\Support\UserIdFields::fields($owner),
            'vip' => \App\Support\UserPayload::value(null, 'worn_vip', $owner, ['vip_img' => '', 'colored_name' => '']),
        ];
    }

    /** A 7-digit public number no other stream has. */
    private function numid(): string
    {
        do {
            $numid = (string) random_int(1000000, 9999999);
        } while (LiveStream::query()->where('numid', $numid)->exists());

        return $numid;
    }

    /**
     * Upload an image already converted to WebP - the returned path is final.
     *
     * The `$async` flag this used to take (default true) queued the conversion
     * and returned the ORIGINAL path, which the job then re-encoded under a new
     * name and deleted. Off-request conversion now goes through
     * ConvertImageToWebPJob directly, dispatched with the row it must move.
     */
    private static function uploadWebp(
        \Illuminate\Http\UploadedFile $file,
        string $folder,
        string $type = 'general'
    ): false|string {

        if (! $file->isValid()) {
            return false;
        }

        $quality = \App\Helpers\WebPHelper::imageQuality($type);

        return \App\Domain\Services\Files\ImageConverter::toWebpAndUpload(
            $file,
            $folder,
            $quality
        );
    }
}

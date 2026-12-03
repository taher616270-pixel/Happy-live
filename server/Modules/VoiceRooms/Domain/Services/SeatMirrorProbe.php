<?php

namespace Modules\VoiceRooms\Domain\Services;

/**
 * Read-only comparison between the engine's seat state and our own
 * `room_microphones` mirror. MEASURES ONLY — there is no write path here.
 *
 * Why this exists before any mirroring code:
 *
 * The UTD Stream team confirmed their `room_seats` is the source of truth,
 * that the "stage" is derived rather than a table, and that where the two
 * sides disagree they win. They also said our `room_microphones` should keep
 * serving history/statistics rather than "who is on which seat right now".
 *
 * But that last part is exactly what it serves today, on MONEY paths:
 * SendGiftService::pkTeamsFromRoomMics() splits PK gift teams out of the live
 * seat rows, and LuckyEngine derives gift-receiver positions from them. Making
 * the table follow the engine is the right move precisely BECAUSE those
 * readers must not be touched — but only once we know how far apart the two
 * sides really are. A silent drift of a few seats is a different project from
 * a silent drift of half of them.
 *
 * Shapes are taken from the vendored kit sources, which are the only written
 * contract we have (the engine publishes no spec for these two endpoints):
 *
 *   GET /rooms/:name/seats
 *     { seat_count, seat_mode, mode_id, rev, requests: [...], seats: [
 *         { seat_index, occupant_identity, locked, reserved_for, attributes }
 *     ] }
 *     — utd_audio_room_kit/lib/src/models/seat_model.dart
 *
 *   GET /rooms/:name/stage
 *     { members: [ { identity, name, role } ] }
 *     — utd_live_room_kit/lib/src/api/stage_api.dart
 *
 * The same values carry DIFFERENT names on the data channel (`index` and
 * `identity` rather than `seat_index` and `occupant_identity`), so both
 * spellings are accepted. Where nothing matches, the probe reports the keys it
 * actually received rather than returning an empty seat map: an unreadable
 * response that called itself "no seats" would agree perfectly with an empty
 * mirror and hand us a measurement of zero drift that means nothing.
 */
class SeatMirrorProbe
{
    /**
     * @param  string  $identitySalt  Keys the pseudonyms written to the log.
     *   A plain hash of a user id is reversible by brute force — a deployment
     *   has a few hundred users — so the log is only non-identifying if the
     *   key is not in it.
     */
    public function __construct(private readonly string $identitySalt)
    {
        // No default on purpose. With one, the container would happily build an
        // UNSALTED probe and the pseudonyms in the log would be a plain hash of
        // a user id — reversible by brute force over a few hundred users, and
        // looking perfectly fine while being so.
        if (trim($identitySalt) === '') {
            throw new \InvalidArgumentException(
                'SeatMirrorProbe needs a non-empty identity salt; an empty one makes the report reversible.'
            );
        }
    }

    /**
     * Wrapper keys the seat list might arrive under, in order of preference.
     *
     * The engine returns the seat list top-level under `seats` alongside
     * `seat_count`, `seat_mode`, `mode_id`, `requests` and `rev` — there is no
     * `data` envelope. `data` is accepted anyway because every other endpoint
     * on this engine uses one, and a probe that dies on a wrapper change tells
     * us nothing.
     */
    private const LIST_KEYS = ['seats', 'data'];

    /**
     * Field names the seat number might arrive under.
     *
     * The REST body says `seat_index`; the data-channel `_seat_update` frame
     * and the room `_seats` metadata say `index` for the same value. `position`
     * is our own column name, accepted so a future engine rename lands softly.
     */
    private const POSITION_KEYS = ['seat_index', 'index', 'position'];

    /**
     * Field names the occupant might arrive under.
     *
     * Same split: REST sends `occupant_identity`, the data channel sends
     * `identity`.
     */
    private const IDENTITY_KEYS = ['occupant_identity', 'identity', 'user_id'];

    /**
     * Reduce an engine seats response to [position => userId].
     *
     * @return array{
     *     shape: string,
     *     occupied: array<int,int>|null,
     *     unmapped_identities: array<int,string>,
     *     response_keys: array<int,string>
     * }
     *   `occupied` is null whenever the response could not be read — never an
     *   empty array, which would be indistinguishable from "all seats empty".
     */
    public function normalizeSeats(?array $response): array
    {
        if ($response === null) {
            return $this->unreadable('unreadable', []);
        }

        $keys = array_map(fn ($k) => (string) $k, array_keys($response));

        [$rows, $shape] = $this->locateSeatRows($response);

        if ($rows === null) {
            return $this->unreadable('unknown', $keys);
        }

        $occupied = [];
        $unmapped = [];

        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }

            $position = $this->firstScalar($row, self::POSITION_KEYS);

            if ($position === null || ! is_numeric($position)) {
                continue;
            }

            $identity = $this->seatIdentity($row);

            // An empty seat is not an occupant — and must not be recorded as
            // one, or every empty seat would read as a disagreement.
            if ($identity === null || $identity === '') {
                continue;
            }

            if (! is_numeric($identity)) {
                // room_microphones.user_id is a bigint. Coercing a non-numeric
                // identity would invent occupant 0 and put a stranger into a
                // gift split, so it is reported rather than mapped.
                $unmapped[] = (string) $identity;

                continue;
            }

            $occupied[(int) $position] = (int) $identity;
        }

        ksort($occupied);

        return [
            'shape' => $shape,
            'occupied' => $occupied,
            'unmapped_identities' => $unmapped,
            'response_keys' => $keys,
        ];
    }

    /**
     * Compare the engine's seat map against ours.
     *
     * The three kinds of disagreement are reported separately because they are
     * three different failures. A seat only we hold is a ghost occupant that
     * would still take a share of a gift split; a seat only the engine holds is
     * an occupant we would pay nothing; and a seat both sides fill with
     * DIFFERENT users is the worst of the three, because each side looks
     * perfectly consistent when read on its own.
     *
     * @param  array<int,int>|null  $engine   [position => userId], null if unreadable
     * @param  array<int,int>  $mirror  [position => userId] from room_microphones
     */
    public function diff(?array $engine, array $mirror): array
    {
        if ($engine === null) {
            return [
                'agrees' => false,
                'engine_unreadable' => true,
                'only_engine' => [],
                'only_mirror' => [],
                'different_user' => [],
                'engine_count' => null,
                'mirror_count' => count($mirror),
            ];
        }

        $onlyEngine = [];
        $onlyMirror = [];
        $different = [];

        foreach ($engine as $position => $userId) {
            if (! array_key_exists($position, $mirror)) {
                $onlyEngine[$position] = $userId;
            } elseif ($mirror[$position] !== $userId) {
                $different[$position] = ['engine' => $userId, 'mirror' => $mirror[$position]];
            }
        }

        foreach ($mirror as $position => $userId) {
            if (! array_key_exists($position, $engine)) {
                $onlyMirror[$position] = $userId;
            }
        }

        return [
            'agrees' => $onlyEngine === [] && $onlyMirror === [] && $different === [],
            'engine_unreadable' => false,
            'only_engine' => $onlyEngine,
            'only_mirror' => $onlyMirror,
            'different_user' => $different,
            'engine_count' => count($engine),
            'mirror_count' => count($mirror),
        ];
    }

    /**
     * Reduce an engine stage response to [identity => role].
     *
     * The stage is DERIVED on the engine side, not a table — "who is still in
     * the room, and is their role host or guest". We must not build a stage
     * table of our own to hold it.
     *
     * This matters beyond seats: the engine warned that a role can change
     * WITHOUT a `participant_role_changed` event. Adding someone to the stage
     * writes `guest`, removing them writes `audience`, and a guest who simply
     * leaves the room is reset to `audience` automatically — all three surface
     * as `stage_*` events only. Anything that mirrors roles has to watch BOTH
     * event families, so the probe records roles from here too.
     *
     * @return array{shape: string, members: array<string,string>|null, response_keys: array<int,string>}
     */
    public function normalizeStage(?array $response): array
    {
        if ($response === null) {
            return ['shape' => 'unreadable', 'members' => null, 'response_keys' => []];
        }

        $keys = array_map(fn ($k) => (string) $k, array_keys($response));

        if (! isset($response['members']) || ! is_array($response['members'])) {
            return ['shape' => 'unknown', 'members' => null, 'response_keys' => $keys];
        }

        $members = [];

        foreach ($response['members'] as $member) {
            if (! is_array($member)) {
                continue;
            }

            $identity = $this->firstScalar($member, self::IDENTITY_KEYS);

            if ($identity === null || (string) $identity === '') {
                continue;
            }

            $role = $this->firstScalar($member, ['role']);

            $members[(string) $identity] = $role === null ? 'unknown' : (string) $role;
        }

        return ['shape' => 'members', 'members' => $members, 'response_keys' => $keys];
    }

    /**
     * @return array{0: array<int,mixed>|null, 1: string}
     */
    private function locateSeatRows(array $response): array
    {
        foreach (self::LIST_KEYS as $key) {
            if (isset($response[$key]) && is_array($response[$key])) {
                return [$response[$key], $key];
            }
        }

        // A bare list of seat objects: list-shaped and every entry an array.
        if ($response !== [] && array_is_list($response) && is_array($response[0])) {
            return [$response, 'list'];
        }

        return [null, 'unknown'];
    }

    private function seatIdentity(array $row): ?string
    {
        $identity = $this->firstScalar($row, self::IDENTITY_KEYS);

        if ($identity !== null) {
            return (string) $identity;
        }

        if (isset($row['participant']) && is_array($row['participant'])) {
            $nested = $this->firstScalar($row['participant'], self::IDENTITY_KEYS);

            return $nested === null ? null : (string) $nested;
        }

        return null;
    }

    /**
     * @param  array<int,string>  $keys
     */
    private function firstScalar(array $row, array $keys): string|int|float|null
    {
        foreach ($keys as $key) {
            if (! array_key_exists($key, $row)) {
                continue;
            }

            $value = $row[$key];

            if (is_string($value) || is_int($value) || is_float($value)) {
                return $value;
            }
        }

        return null;
    }

    /**
     * @param  array<int,string>  $keys
     */
    private function unreadable(string $shape, array $keys): array
    {
        return [
            'shape' => $shape,
            'occupied' => null,
            'unmapped_identities' => [],
            'response_keys' => $keys,
        ];
    }

    /**
     * Parse the LIVE seat store: the `rooms.microphone` column.
     *
     * Measured 2026-09-23 on all five deployments: `room_microphones` holds
     * zero rows and MAX(id)=0 — never written to once — while this column is
     * populated on 100% of rooms. It is the only side worth comparing the
     * engine against.
     *
     * Format, per MicService::changeMicStatus(): comma-separated, the INDEX is
     * the seat position (index 0 is the owner's seat), each element either
     * "userId#status" or a bare value.
     *
     * @return array<int,int> [position => userId], occupied seats only
     */
    public function parseLegacyMicString(?string $micString): array
    {
        if ($micString === null || trim($micString) === '') {
            return [];
        }

        $occupied = [];

        foreach (explode(',', $micString) as $position => $element) {
            $element = trim($element);

            if ($element === '') {
                continue;
            }

            $userId = str_contains($element, '#')
                ? explode('#', $element, 2)[0]
                : $element;

            if (! is_numeric($userId) || (int) $userId <= 0) {
                // "0" and "0#1" are an EMPTY seat (a status with no occupant),
                // not occupant zero.
                continue;
            }

            $occupied[(int) $position] = (int) $userId;
        }

        return $occupied;
    }

    /**
     * Replace every user id in a diff with a stable pseudonym, for logging.
     *
     * Seat numbers and counts are kept: they carry no personal data and the
     * drift is unreadable without them. The same user keeps the same pseudonym
     * within a deployment, so "the same person moved seats" stays visible —
     * which is the only thing the measurement needed the id for.
     */
    public function redact(array $diff): array
    {
        foreach (['only_engine', 'only_mirror'] as $key) {
            $diff[$key] = array_map(fn ($id) => $this->pseudonym($id), $diff[$key]);
        }

        $diff['different_user'] = array_map(
            fn ($pair) => [
                'engine' => $this->pseudonym($pair['engine']),
                'mirror' => $this->pseudonym($pair['mirror']),
            ],
            $diff['different_user']
        );

        return $diff;
    }

    /**
     * Stage roles without the identities: who holds which role is the
     * measurement, which account they are is not.
     *
     * @param  array<string,string>|null  $members
     * @return array<string,string>|null
     */
    public function redactStage(?array $members): ?array
    {
        if ($members === null) {
            return null;
        }

        $out = [];

        foreach ($members as $identity => $role) {
            $out[$this->pseudonym($identity)] = $role;
        }

        return $out;
    }

    private function pseudonym(int|string $id): string
    {
        return substr(hash_hmac('sha256', (string) $id, $this->identitySalt), 0, 10);
    }
}

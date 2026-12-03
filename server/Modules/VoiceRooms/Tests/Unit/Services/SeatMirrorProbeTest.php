<?php

namespace Modules\VoiceRooms\Tests\Unit\Services;

use Modules\VoiceRooms\Domain\Services\SeatMirrorProbe;
use PHPUnit\Framework\TestCase;

/**
 * #196 / engine reply — MEASURE THE SEAT MIRROR BEFORE WRITING TO IT.
 *
 * The engine team confirmed `room_seats` is the source of truth and that our
 * `room_microphones` is not supposed to answer "who is on which seat right
 * now". But that is exactly what it answers today, on MONEY paths:
 * SendGiftService::pkTeamsFromRoomMics() splits PK gift teams from it, and
 * LuckyEngine positions gift receivers from it. So nothing writes to that
 * table until we know how far apart the two sides actually are.
 *
 * This probe is READ-ONLY by construction. It compares and reports; there is
 * no write path in it at all.
 *
 * The shapes below are the ones the vendored kit sources document — the only
 * written contract for these two endpoints. The REST body and the data-channel
 * frame carry the SAME values under DIFFERENT names (`seat_index` /
 * `occupant_identity` vs `index` / `identity`), so both are pinned here.
 *
 * An unknown shape must report itself loudly — a normalizer that quietly
 * returns "0 seats" for a shape it failed to parse would report perfect
 * agreement with an empty table and send us writing on a false number.
 */
class SeatMirrorProbeTest extends TestCase
{
    private SeatMirrorProbe $probe;

    protected function setUp(): void
    {
        parent::setUp();
        // Plain PHPUnit, not Tests\TestCase: the probe is pure comparison
        // logic with no framework dependency, so it needs no application and
        // no test database.
        $this->probe = new SeatMirrorProbe('test-secret');
    }

    /**
     * The real REST body, as the kit's seat_model.dart documents it.
     */
    public function test_it_reads_the_documented_rest_seats_body(): void
    {
        $result = $this->probe->normalizeSeats([
            'seat_count' => 9,
            'seat_mode' => 'free',
            'mode_id' => null,
            'rev' => 17,
            'requests' => [['id' => 3, 'identity' => '999']],
            'seats' => [
                ['seat_index' => 0, 'occupant_identity' => '524', 'locked' => 0, 'reserved_for' => null],
                ['seat_index' => 1, 'occupant_identity' => null, 'locked' => 1, 'reserved_for' => null],
                ['seat_index' => 2, 'occupant_identity' => '77', 'locked' => 0, 'reserved_for' => null],
            ],
        ]);

        $this->assertSame('seats', $result['shape']);
        // Seat 1 is locked AND empty — locked is not occupied.
        $this->assertSame([0 => 524, 2 => 77], $result['occupied']);
    }

    public function test_it_reads_seats_wrapped_under_a_seats_key(): void
    {
        $result = $this->probe->normalizeSeats([
            'seats' => [
                ['position' => 1, 'identity' => '524'],
                ['position' => 2, 'identity' => '77'],
            ],
        ]);

        $this->assertSame('seats', $result['shape']);
        $this->assertSame([1 => 524, 2 => 77], $result['occupied']);
    }

    public function test_it_reads_seats_wrapped_under_a_data_key(): void
    {
        $result = $this->probe->normalizeSeats([
            'data' => [['position' => 3, 'identity' => '9']],
        ]);

        $this->assertSame('data', $result['shape']);
        $this->assertSame([3 => 9], $result['occupied']);
    }

    public function test_it_reads_a_bare_list_of_seats(): void
    {
        $result = $this->probe->normalizeSeats([
            ['position' => 0, 'identity' => '4'],
        ]);

        $this->assertSame('list', $result['shape']);
        $this->assertSame([0 => 4], $result['occupied']);
    }

    /**
     * The webhook payload calls it `seat.index` while our column is
     * `position` — whether they share an origin is one of the things this
     * probe exists to find out, so accept both spellings.
     *
     * @dataProvider positionSpellings
     */
    public function test_it_accepts_every_spelling_of_the_seat_number(string $key): void
    {
        $result = $this->probe->normalizeSeats(['seats' => [[$key => 5, 'identity' => '1']]]);

        $this->assertSame([5 => 1], $result['occupied']);
    }

    public static function positionSpellings(): array
    {
        return [['position'], ['index'], ['seat_index']];
    }

    /**
     * @dataProvider identitySpellings
     */
    public function test_it_accepts_every_spelling_of_the_occupant(array $seat): void
    {
        $result = $this->probe->normalizeSeats(['seats' => [$seat]]);

        $this->assertSame([1 => 42], $result['occupied']);
    }

    public static function identitySpellings(): array
    {
        return [
            'identity' => [['position' => 1, 'identity' => '42']],
            'occupant_identity' => [['position' => 1, 'occupant_identity' => '42']],
            'user_id' => [['position' => 1, 'user_id' => 42]],
            'nested participant' => [['position' => 1, 'participant' => ['identity' => '42']]],
        ];
    }

    public function test_an_empty_seat_is_not_an_occupant(): void
    {
        $result = $this->probe->normalizeSeats([
            'seats' => [
                ['position' => 1, 'identity' => null],
                ['position' => 2, 'identity' => ''],
                ['position' => 3, 'identity' => '7'],
            ],
        ]);

        $this->assertSame([3 => 7], $result['occupied']);
    }

    public function test_a_non_numeric_identity_is_reported_not_silently_dropped(): void
    {
        // Our room_microphones.user_id is a bigint. If the engine ever sends a
        // non-numeric identity, coercing it to 0 would invent an occupant.
        $result = $this->probe->normalizeSeats([
            'seats' => [['position' => 1, 'identity' => 'guest-abc']],
        ]);

        $this->assertSame([], $result['occupied']);
        $this->assertSame(['guest-abc'], $result['unmapped_identities']);
    }

    public function test_an_unrecognised_shape_reports_itself_instead_of_pretending_to_be_empty(): void
    {
        $result = $this->probe->normalizeSeats(['rows' => [['slot' => 1]]]);

        $this->assertSame('unknown', $result['shape']);
        $this->assertNull($result['occupied']);
        $this->assertSame(['rows'], $result['response_keys']);
    }

    public function test_a_null_response_is_unreadable_not_empty(): void
    {
        $result = $this->probe->normalizeSeats(null);

        $this->assertSame('unreadable', $result['shape']);
        $this->assertNull($result['occupied']);
    }

    public function test_it_reports_agreement_when_both_sides_match(): void
    {
        $diff = $this->probe->diff([1 => 524, 2 => 77], [1 => 524, 2 => 77]);

        $this->assertTrue($diff['agrees']);
        $this->assertSame([], $diff['only_engine']);
        $this->assertSame([], $diff['only_mirror']);
        $this->assertSame([], $diff['different_user']);
    }

    public function test_it_names_every_kind_of_disagreement_separately(): void
    {
        $diff = $this->probe->diff(
            // engine
            [1 => 524, 2 => 77, 3 => 10],
            // mirror
            [1 => 524, 2 => 99, 4 => 55],
        );

        $this->assertFalse($diff['agrees']);
        // Seat 3 is filled on the engine and empty for us.
        $this->assertSame([3 => 10], $diff['only_engine']);
        // Seat 4 is filled for us and empty on the engine — a ghost occupant,
        // the kind that would take a share of a gift split.
        $this->assertSame([4 => 55], $diff['only_mirror']);
        // Seat 2 is filled on both sides by DIFFERENT users — the worst case,
        // because it looks consistent from either side alone.
        $this->assertSame([2 => ['engine' => 77, 'mirror' => 99]], $diff['different_user']);
    }

    public function test_a_diff_against_an_unreadable_engine_side_is_not_agreement(): void
    {
        $diff = $this->probe->diff(null, [1 => 5]);

        $this->assertFalse($diff['agrees']);
        $this->assertTrue($diff['engine_unreadable']);
    }

    // ── Stage ────────────────────────────────────────────────────────────
    //
    // The stage is DERIVED on their side, not a table, and we must not build
    // one. It is probed because a role can change with NO
    // `participant_role_changed` event at all: adding to the stage writes
    // `guest`, removing writes `audience`, and a guest who leaves the room is
    // reset to `audience` automatically — all three arrive as `stage_*` only.

    public function test_it_reads_the_documented_stage_body(): void
    {
        $result = $this->probe->normalizeStage([
            'members' => [
                ['identity' => '524', 'name' => 'Host', 'role' => 'host'],
                ['identity' => '77', 'name' => 'Guest', 'role' => 'guest'],
            ],
        ]);

        $this->assertSame('members', $result['shape']);
        // The host is KEPT, not filtered: this is a measurement of who holds
        // which role, and dropping the host would hide a role change on them.
        $this->assertSame(['524' => 'host', '77' => 'guest'], $result['members']);
    }

    public function test_a_stage_member_with_no_role_is_recorded_as_unknown(): void
    {
        $result = $this->probe->normalizeStage(['members' => [['identity' => '5']]]);

        $this->assertSame(['5' => 'unknown'], $result['members']);
    }

    public function test_an_unreadable_stage_is_not_an_empty_stage(): void
    {
        $this->assertNull($this->probe->normalizeStage(null)['members']);
        $this->assertNull($this->probe->normalizeStage(['rows' => []])['members']);
        $this->assertSame('unknown', $this->probe->normalizeStage(['rows' => []])['shape']);
    }

    // ── The REAL live seat store ─────────────────────────────────────────
    //
    // Measured 2026-09-23 on all five deployments: room_microphones holds ZERO
    // rows and its auto-increment has NEVER been used (MAX(id)=0) — the table
    // has never been written to once. The live seat state is the legacy
    // `rooms.microphone` column, populated on 100% of rooms (on every client
    // measured).
    //
    // So the mirror side of this comparison has to read that column. Comparing
    // the engine against room_microphones would report every occupied engine
    // seat as a disagreement and call it "100% drift", which measures nothing.
    //
    // Format (see MicService::changeMicStatus): comma-separated, the INDEX is
    // the seat position, index 0 is the owner's seat, and each element is
    // either "userId#status" or a bare value.

    public function test_it_parses_the_live_mic_column(): void
    {
        // Seat 0 empty, seat 1 user 524, seat 2 empty, seat 3 user 77.
        $this->assertSame(
            [1 => 524, 3 => 77],
            $this->probe->parseLegacyMicString('0#1,524#0,0,77#1')
        );
    }

    public function test_a_bare_numeric_element_is_an_occupant_without_a_status(): void
    {
        $this->assertSame([0 => 5, 2 => 9], $this->probe->parseLegacyMicString('5,0,9'));
    }

    public function test_an_absent_mic_column_is_an_empty_seat_map(): void
    {
        $this->assertSame([], $this->probe->parseLegacyMicString(null));
        $this->assertSame([], $this->probe->parseLegacyMicString(''));
        // A row of empty seats is empty, not a row of occupant 0.
        $this->assertSame([], $this->probe->parseLegacyMicString('0,0,0#1'));
    }

    // ── No user identifiers in the log ───────────────────────────────────
    //
    // The probe is about to run against a deployment with real users. The
    // measurement needs "is this the SAME user in a different seat?", which a
    // stable pseudonym answers; it never needs the id itself.

    public function test_it_never_writes_a_user_id_into_the_report(): void
    {
        $diff = $this->probe->diff([1 => 524, 3 => 10], [1 => 99, 2 => 77]);
        $redacted = $this->probe->redact($diff);

        $flat = json_encode($redacted);

        foreach (['524', '99', '77', '10'] as $id) {
            $this->assertStringNotContainsString($id, $flat, "raw user id {$id} leaked into the report");
        }

        // Seat numbers survive — they are not personal and the drift is
        // meaningless without them.
        $this->assertSame([2], array_keys($redacted['only_mirror']));
        $this->assertSame([3], array_keys($redacted['only_engine']));
    }

    public function test_the_same_user_gets_the_same_pseudonym_so_a_moved_seat_is_still_visible(): void
    {
        // User 524 sat in seat 1 on the engine and seat 4 for us: a MOVE, not
        // two unrelated occupants. The report has to still show that.
        $redacted = $this->probe->redact($this->probe->diff([1 => 524], [4 => 524]));

        $this->assertSame(
            $redacted['only_engine'][1],
            $redacted['only_mirror'][4]
        );
    }

    public function test_different_users_get_different_pseudonyms(): void
    {
        $redacted = $this->probe->redact($this->probe->diff([1 => 524], [1 => 77]));

        $this->assertNotSame(
            $redacted['different_user'][1]['engine'],
            $redacted['different_user'][1]['mirror']
        );
    }

    public function test_the_pseudonym_depends_on_a_secret_so_the_log_cannot_be_reversed(): void
    {
        // A plain hash of a user id is reversible by brute force: there are
        // only a few hundred users per deployment. Keying it on a secret the
        // log does not contain is what makes the pseudonym worth anything.
        $other = new SeatMirrorProbe('a-different-secret');

        $mine = $this->probe->redact($this->probe->diff([1 => 524], []));
        $theirs = $other->redact($other->diff([1 => 524], []));

        $this->assertNotSame($mine['only_engine'][1], $theirs['only_engine'][1]);
    }

    public function test_stage_roles_are_reported_without_identities(): void
    {
        $stage = $this->probe->normalizeStage([
            'members' => [['identity' => '524', 'role' => 'host']],
        ]);

        $redacted = $this->probe->redactStage($stage['members']);

        $this->assertSame(['host'], array_values($redacted));
        $this->assertArrayNotHasKey('524', $redacted);
    }
}

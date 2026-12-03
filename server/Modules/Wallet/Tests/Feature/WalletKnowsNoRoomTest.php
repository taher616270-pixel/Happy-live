<?php

declare(strict_types=1);

namespace Modules\Wallet\Tests\Feature;

use Illuminate\Http\Request;
use Modules\Wallet\Enum\UserCoinLogType;
use Modules\Wallet\Http\Resources\UserCoinLogItemResource;
use Modules\Wallet\Http\Resources\UserCoinLogResource;
use Tests\TestCase;

/**
 * The wallet knows no room, no PK and no seat (owner 2026-11-06): the coin log types of those sources, their texts, their cache key and their
 * permissions are gone from the code. An old ledger row that carries one of those types is still on the server, so it is shown under the
 * generic name and never makes the history screen fail.
 *
 * This file is the one place that still spells the retired names (the old rows are the subject), so the scan skips it. The scan also skips the
 * migrations (and their tests), which are the central cleanup of the tables.
 */
final class WalletKnowsNoRoomTest extends TestCase
{
    private const RETIRED = ['room_target', 'room_boom', 'room_cup', 'room_level', 'create_room', 'pk_event', 'gift_room_audio', 'gift_room_live'];

    /** Types no feature registers, so the result does not depend on which features are on in this install. */
    private const UNREGISTERED = ['retired_type_one', 'retired_type_two', 'retired_type_three'];

    /**
     * The files that still spell one of those words, and why: each is only a string or a label, none holds room logic. The list only goes down: a file that stops naming the word has to leave it
     * (test_each_file_of_the_baseline_still_names_a_room).
     *
     * @var array<string, string>
     */
    private const BASELINE = [
        'Tests/Fixtures/command-registries-golden.json' => 'the golden of what every installed feature registers (media targets, failed-job rules): the class names of other features, data only',
        'Services/Ledger/HasChargedCall.php' => 'a comment: a conversion of room earnings is not a charge (the code reads the ledger, it names no room)',
        'Support/AppProfit/AppProfitReport.php' => 'PK is one of the acronyms written in capitals in a feature name on the profit page (display only)',
        'Support/Recharge/RechargeCommission.php' => 'SOURCE_ROOM_EARNINGS: the source tag the rooms feature books its earnings conversion under (Invitation 1.4.0 allowlist); moving it to the rooms is for the owner of that call',
        'Tests/Feature/WalletBigNumbersTest.php' => 'the original Arabic column COMMENT of users.points, restored verbatim by the DDL test',
    ];

    /** @return list<string> the files of the wallet that name a room, a PK or a seat, with the words */
    private function filesNamingARoom(): array
    {
        $root = str_replace('\\', '/', base_path('Modules/Wallet'));
        $hits = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            $path = str_replace('\\', '/', $file->getPathname());
            $rel = substr($path, strlen($root) + 1);
            if (! preg_match('/\.(php|json|md)$/', $path)
                || preg_match('#^(Database/(Migrations|Replays)/|Tests/Feature/Migrations/)#', $rel)
                || in_array($rel, ['CHANGELOG.md', 'signature.json', 'Database/migrations.inventory.json', 'Tests/Feature/WalletKnowsNoRoomTest.php', 'Tests/Feature/Admin/UserSettingWritesOnlyItsOwnFieldsTest.php', 'Tests/Feature/Api/U3PrivilegeNumbersAndMovedEndpointsTest.php'], true)) {
                continue;
            }
            // feature.json lists the migrations by file name; a name that already ran on a live server cannot change
            $text = (string) preg_replace('/"\d{4}_\d{2}_\d{2}_\d{6}_[a-z0-9_]+"/', '""', (string) file_get_contents($path));
            if (preg_match_all('/(?<![a-z])rooms?(?![a-z])|room_|غرف|\bpk\b|pk_event|seatscard|roomboom/iu', $text, $m)) {
                $hits[] = $rel . ' : ' . implode(', ', array_unique($m[0]));
            }
        }

        sort($hits);

        return $hits;
    }

    public function test_no_file_of_the_wallet_names_a_room_a_pk_or_a_seat(): void
    {
        $hits = array_values(array_filter($this->filesNamingARoom(), fn (string $h): bool => ! array_key_exists(explode(' : ', $h)[0], self::BASELINE)));

        $this->assertSame([], $hits, "words of the rooms in the wallet's files:\n" . implode("\n", $hits));
    }

    public function test_each_file_of_the_baseline_still_names_a_room(): void
    {
        $naming = array_map(fn (string $h): string => explode(' : ', $h)[0], $this->filesNamingARoom());

        $this->assertSame([], array_values(array_diff(array_keys(self::BASELINE), $naming)), 'a file of the baseline no longer names a room: remove it from the list');
    }

    public function test_the_ledger_types_of_those_sources_are_not_cases_any_more(): void
    {
        foreach (self::RETIRED as $type) {
            $this->assertNull(UserCoinLogType::tryFrom($type), "{$type} is still a case");
        }
    }

    public function test_an_old_row_of_a_retired_type_is_shown_under_the_generic_name_in_both_histories(): void
    {
        foreach (self::UNREGISTERED as $type) {
            $row = (object) ['id' => 1, 'type' => $type, 'sub_type' => 'x', 'item_name' => $type, 'amount' => 70, 'coin' => 70,
                'amount_before' => 5, 'feature_type' => null, 'created_at' => '2026-01-01 10:00:00', 'user' => null];

            $list = (new UserCoinLogResource($row))->toArray(Request::create('/'));
            $this->assertSame('Wallet activity', $list['title'], $type);
            $this->assertSame('Wallet activity', $list['item_name'], $type);
            $this->assertSame(70, $list['amount'], $type);
            $this->assertSame($type, $list['type'], 'the stored type is passed through untouched');

            $item = (new UserCoinLogItemResource($row))->toArray(Request::create('/'));
            $this->assertSame('Wallet activity', $item['title'], $type);
            $this->assertSame(70, (int) $item['amount'], $type);
        }
    }
}

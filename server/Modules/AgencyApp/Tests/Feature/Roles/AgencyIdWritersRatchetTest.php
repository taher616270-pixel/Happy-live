<?php

namespace Modules\AgencyApp\Tests\Feature\Roles;

use PHPUnit\Framework\TestCase;

/**
 * users.agency_id is the host's membership: it changes through the agencies (the membership, which closes the month's row and keeps the
 * owner of a host agency a host in it, owner 11-14), and another feature lets a user go through the port `agencies.release_member`. Every
 * write of an agency_id is counted here, file by file: a model's property on any variable, `SET agency_id` in raw SQL, an update or a
 * forceFill with the key on any variable, and an insert or a create on users. A new one is red, one taken out shrinks these lists (plan card
 * 2; Adam 11-14; Omar 11-15: the property on `$acc`, an update on `$row` and a raw UPDATE were not seen). The agencies' own writers are
 * counted too, against their own list. Tests, migrations, replays, seeders and factories are not counted; `$this->agency_id =` (a class's own
 * property, the exports) is no write of a row.
 */
final class AgencyIdWritersRatchetTest extends TestCase
{
    /** file => writes counted in it, outside the agencies */
    private const ALLOWED = [
        // not users: charges.agency_id (null, a charge made by the panel / a country account, no charge agency in it)
        'Modules/AdminPositions/Services/EntityWalletService.php' => 1,
        // not users: bd_invitations.agency_id, the agency the invited owner's yes opened (bd 1.2.145, 11-22)
        'Modules/Bd/Services/BdInvitations.php' => 1,
        'Modules/PaymentGateways/Admin/Actions/UsersChargeAction.php' => 1,
        // not users: charges.agency_id of the charge row a charge agency's top-up or withdrawal writes
        'Modules/PaymentGateways/Services/AgencyTopupService.php' => 1,
        'Modules/PaymentGateways/Services/AgencyWithdrawService.php' => 1,
        'Modules/PaymentGateways/Services/ShippingAgencyCoinsEngine.php' => 2,
        // not users: target_system_switch_hosts.agency_id, the agency a host's carry was written in
        'Modules/Targets/Jobs/SettleTargetSystemSwitch.php' => 1,
    ];

    /** file => writes counted in it, inside the agencies: the membership and the screens that save an agency's owner */
    private const AGENCIES_OWN = [
        // the owner change of the panel's agency form (AgencyController's save rules, a trait of it since the agencies split, card 9)
        'Modules/AgencyApp/Http/Controllers/Admin/AgencySaveRules.php' => 2,
        'Modules/AgencyApp/Http/Controllers/web/UserAgencyActionsController.php' => 1,
        'Modules/AgencyApp/Observers/AgencyObserver.php' => 2,
        'Modules/AgencyApp/Services/Agencies/AgencyMembersMove.php' => 1,
        'Modules/AgencyApp/Services/EloquentAgencyMembership.php' => 2,
        'Modules/AgencyApp/Support/Agencies/NullAgencyMembership.php' => 2,
    ];

    private const PATTERNS = [
        // a model's column on any variable (`$acc->agency_id = 0`), not a comparison, not an array arrow, not the class's own property
        '/(?<!\$this)->agency_id\s*=(?![=>])/',
        // raw SQL: `UPDATE ... SET ..., agency_id = ...` before any WHERE (a WHERE on agency_id is a read)
        '/\bSET\b(?:(?!\bWHERE\b)[^;]){0,300}?\bagency_id\s*=(?!=)/',
        // an update or a forceFill on any variable or query with the key in its array
        "/->(update|forceFill)\\(\\s*\\[[^\\]]*?'agency_id'\\s*=>/s",
        // an insert or a create on users with the key
        "/(User::|table\\(\\s*'users'\\s*\\))[^;]*?\\b(insert|insertGetId|updateOrInsert|create|forceCreate|firstOrCreate|updateOrCreate)\\(\\s*\\[[^\\]]*?'agency_id'\\s*=>/s",
        // Omar 11-15 (P3): the model's setter on any variable
        "/->setAttribute\\(\\s*'agency_id'\\s*,/",
        // Omar 11-15 (P3): a write whose array is built by array_merge, the key in any of its arrays
        "/->(update|forceFill|fill|insert|insertGetId|updateOrInsert|create|forceCreate|firstOrCreate|updateOrCreate)\\(\\s*array_merge\\([^;]*?'agency_id'\\s*=>/s",
        // Omar 11-15 (P3): increment / decrement of the column, or the key among the extra columns they write
        "/->(increment|decrement)(Each)?\\(\\s*'agency_id'/",
        "/->(increment|decrement)\\(\\s*'[a-z_]+'\\s*,[^;]*?\\[[^\\]]*?'agency_id'\\s*=>/s",
    ];

    /** writes in one source: a match counted once whatever patterns end on it */
    private static function writes(string $src): int
    {
        $ends = [];
        foreach (self::PATTERNS as $pattern) {
            preg_match_all($pattern, $src, $matches, PREG_OFFSET_CAPTURE);
            foreach ($matches[0] as [$text, $offset]) {
                $ends[$offset + strlen($text)] = true;
            }
        }

        return count($ends);
    }

    public function test_users_agency_id_is_written_by_the_agencies_and_the_counted_writers_only(): void
    {
        $root = dirname(__DIR__, 5);
        $outside = [];
        $own = [];
        foreach (['Modules', 'app'] as $top) {
            $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/' . $top, \FilesystemIterator::SKIP_DOTS));
            foreach ($files as $file) {
                $rel = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
                if (! str_ends_with($rel, '.php') || preg_match('#/(Tests|tests)/|/Database/(Migrations|Replays|Seeders|factories|Factories)/#', $rel)) {
                    continue;
                }
                $src = (string) file_get_contents($file->getPathname());
                if (! str_contains($src, 'agency_id')) {
                    continue;
                }
                $n = self::writes($src);
                if ($n > 0) {
                    if (str_starts_with($rel, 'Modules/AgencyApp/')) {
                        $own[$rel] = $n;
                    } else {
                        $outside[$rel] = $n;
                    }
                }
            }
        }
        ksort($outside);
        ksort($own);
        $allowed = self::ALLOWED;
        ksort($allowed);
        $agencies = self::AGENCIES_OWN;
        ksort($agencies);

        $this->assertSame($allowed, $outside, 'users.agency_id changes through the agencies: another feature calls agencies.release_member');
        $this->assertSame($agencies, $own, 'a new writer of agency_id in the agencies: a join goes through AgencyMembership (the owner\'s rule, the label)');
    }

    /** the shapes the scan must see, and the reads it must not count */
    public function test_the_scan_sees_every_shape_of_a_write_and_no_read(): void
    {
        foreach ([
            '$acc->agency_id = 0;',
            '$row->agency_id=$id;',
            '$row->update([\'agency_id\' => 9]);',
            '$row->forceFill([\'is_host\' => 1, \'agency_id\' => 9])->save();',
            'DB::update("UPDATE users SET agency_id = 0 WHERE id = ?", [$id]);',
            'DB::statement(\'UPDATE users SET is_host = 0, agency_id = ? WHERE id = ?\');',
            'User::query()->create([\'name\' => $n, \'agency_id\' => 3]);',
            'DB::table(\'users\')->insert([\'agency_id\' => 3]);',
            '$user->setAttribute(\'agency_id\', 0)->save();',
            '$row->update(array_merge($common, [\'agency_id\' => 9]));',
            'User::whereKey($id)->update(array_merge([\'agency_id\' => 0], $rest));',
            'DB::table(\'users\')->where(\'id\', $id)->increment(\'agency_id\');',
            'DB::table(\'users\')->where(\'id\', $id)->increment(\'diamond\', 5, [\'agency_id\' => 9]);',
        ] as $write) {
            $this->assertSame(1, self::writes('<?php ' . $write), 'not seen: ' . $write);
        }
        foreach ([
            '$this->agency_id = $agencyId;',
            'if ($user->agency_id == 0) {}',
            '$a = [\'x\' => $user->agency_id];',
            '$q->where(\'agency_id\', $id)->get();',
            'DB::update(\'UPDATE agencies SET monthly_activity = 0 WHERE agency_id = ?\');',
            'User::where(\'agency_id\', 1)->update([\'is_host\' => 0]);',
            '$id = $user->getAttribute(\'agency_id\');',
            'return array_merge($payload, [\'agency_id\' => $user->agency_id]);',
            'User::where(\'agency_id\', 1)->increment(\'diamond\', 5);',
            'User::where(\'agency_id\', 1)->update(array_merge($a, [\'is_host\' => 0]));',
        ] as $read) {
            $this->assertSame(0, self::writes('<?php ' . $read), 'counted, but no write: ' . $read);
        }
    }
}

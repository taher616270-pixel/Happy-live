<?php

namespace Modules\AgencyApp\Tests\Feature\Roles;

use PHPUnit\Framework\TestCase;

/**
 * users.type_user is a label of the user's roles (owner 11-14) and UserRoles::sync is its one writer. Every other write of it in the code
 * (an assignment, a key of an update/insert/fill array, a writable form field) is counted here, file by file: a new writer is red, and a
 * card that takes one out shrinks this list (the plan's cards: Bd 4, AdminPositions 5, Wallet 6, Form 7). Tests, migrations, replays,
 * seeders and factories are not counted.
 */
final class TypeUserWritersRatchetTest extends TestCase
{
    /** file => writes counted in it */
    private const ALLOWED = [
        // the one writer: the UPDATE of sync() and the model's copy of what it wrote (syncModel)
        'Modules/AgencyApp/Support/Roles/UserRoles.php' => 2,
        // the membership of a base without the agencies: bound nowhere, no roles to read there
        'Modules/AgencyApp/Support/Agencies/NullAgencyMembership.php' => 2,
        // card 7: grantUserRole merges a role into the number
        'Modules/Form/Http/Controllers/FormRequestController.php' => 2,
        // not the column: the ranking's answer objects carry a `type_user` key
        'Modules/Ranking/Services/RankingService.php' => 3,
    ];

    private const PATTERNS = [
        '/->type_user\s*=(?![=>])/',
        "/\\[\\s*'type_user'\\s*\\]\\s*=(?![=>])/",
        "/\\b(update|insert|insertGetId|updateOrInsert|create|forceFill|fill|firstOrCreate|updateOrCreate|forceCreate)\\(\\s*(\\[[^\\]]*?)?\\[[^\\]]*?'type_user'\\s*=>/s",
        "/->(number|select|text|radio|hidden|switch|decimal|currency)\\(\\s*'type_user'/",
        "/field\\(\\s*\\\$form,\\s*'(?!display')[a-z]+',\\s*'type_user'/",
        // Omar 11-15 (P3): the model's setter, a write whose array array_merge builds, increment / decrement (the column or an extra one)
        "/->setAttribute\\(\\s*'type_user'\\s*,/",
        "/->(update|forceFill|fill|insert|insertGetId|updateOrInsert|create|forceCreate|firstOrCreate|updateOrCreate)\\(\\s*array_merge\\([^;]*?'type_user'\\s*=>/s",
        "/->(increment|decrement)(Each)?\\(\\s*'type_user'/",
        "/->(increment|decrement)\\(\\s*'[a-z_]+'\\s*,[^;]*?\\[[^\\]]*?'type_user'\\s*=>/s",
    ];

    private static function writes(string $src): int
    {
        $n = 0;
        foreach (self::PATTERNS as $pattern) {
            $n += preg_match_all($pattern, $src);
        }

        return $n;
    }

    /** the shapes the scan must see, and the reads it must not count */
    public function test_the_scan_sees_every_shape_of_a_write_and_no_read(): void
    {
        foreach ([
            '$user->type_user = 1;',
            '$row[\'type_user\'] = 2;',
            '$user->update([\'type_user\' => 1]);',
            '$form->number(\'type_user\');',
            '$user->setAttribute(\'type_user\', 1)->save();',
            '$row->update(array_merge($common, [\'type_user\' => 3]));',
            'DB::table(\'users\')->where(\'id\', $id)->increment(\'type_user\');',
            'DB::table(\'users\')->where(\'id\', $id)->decrement(\'diamond\', 5, [\'type_user\' => 0]);',
        ] as $write) {
            $this->assertSame(1, self::writes('<?php ' . $write), 'not seen: ' . $write);
        }
        foreach ([
            'if ($user->type_user == 1) {}',
            '$q->where(\'type_user\', 1)->get();',
            '$t = $user->getAttribute(\'type_user\');',
            'return array_merge($payload, [\'type_user\' => $user->type_user]);',
            'User::where(\'type_user\', 1)->increment(\'diamond\', 5);',
        ] as $read) {
            $this->assertSame(0, self::writes('<?php ' . $read), 'counted, but no write: ' . $read);
        }
    }

    public function test_type_user_is_written_by_user_roles_sync_and_the_counted_writers_only(): void
    {
        $root = dirname(__DIR__, 5);
        $found = [];
        foreach (['Modules', 'app'] as $top) {
            $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/' . $top, \FilesystemIterator::SKIP_DOTS));
            foreach ($files as $file) {
                $rel = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
                if (! str_ends_with($rel, '.php') || preg_match('#/(Tests|tests)/|/Database/(Migrations|Replays|Seeders|factories|Factories)/#', $rel)) {
                    continue;
                }
                $src = (string) file_get_contents($file->getPathname());
                if (! str_contains($src, 'type_user')) {
                    continue;
                }
                $n = self::writes($src);
                if ($n > 0) {
                    $found[$rel] = $n;
                }
            }
        }
        ksort($found);
        $allowed = self::ALLOWED;
        ksort($allowed);

        $this->assertSame($allowed, $found, 'users.type_user is written by UserRoles::sync alone: a new writer goes through it; a writer taken out leaves this list');
    }
}

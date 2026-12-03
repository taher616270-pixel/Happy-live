<?php

namespace Modules\VoiceRooms\Tests\Feature\Regression;

use Tests\Feature\Regression\RegressionTestCase;

use App\Models\Admin;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\DetectsAdminExceptionPanel;
use Tests\Concerns\ProvisionsAdminRbac;

/**
 * Standing guard: user-controlled text rendered by a rooms-grid column is
 * escaped exactly once, on every portal.
 *
 * The bug this exists for
 * -----------------------
 * rooms.room_name is set by the room owner from inside the app. All three
 * copies of RoomController build the room cell as a raw HTML string inside a
 * display() callback and interpolate the name into it. The admin copy escaped
 * it; the region and country copies did not, so this reached the page verbatim
 * and the browser built a real element out of it:
 *
 *     <span style="cursor: pointer;"><img src="x" onerror="alert(1)">ZZ...</span>
 *
 * That is script execution inside a signed-in region/country manager's admin
 * session, triggered by any ordinary user renaming their own room. Not a
 * display defect - session takeover.
 *
 * Why it also asserts "not escaped twice"
 * ---------------------------------------
 * The admin copy escaped with e() AND htmlspecialchars(), and truncated to 50
 * characters BETWEEN the two - so a cut could land inside an entity and split
 * it back into live markup, and an ordinary room called "A & B" printed as
 * "A &amp;amp; B". Safe-but-wrong is still wrong, and copying that into the
 * portals was the easy mistake. Correct order: drop invalid UTF-8, strip
 * control characters, truncate while raw, escape once.
 *
 * Why it does not extend RegressionTestCase
 * ------------------------------------
 * That base skips when the wallet tables are absent. A security regression
 * guard that goes green-by-skipping because an unrelated module is mid-migration
 * is the exact false green this suite keeps paying for. This one declares the
 * tables it actually needs.
 *
 * Adding a column: if it renders anything a user can type, add it to
 * seedRoomsWithPayloads() and give it a marker. Do not add such a column to the
 * grid without adding it here.
 */
class RoomGridEscapesUserControlledFieldsTest extends \Tests\TestCase
{
    use DatabaseTransactions;
    use DetectsAdminExceptionPanel;
    use ProvisionsAdminRbac;

    /**
     * Stored raw in a user-controlled column; each must come back as text.
     * Kept short: the column truncates at 50 characters and a cut payload would
     * weaken the assertion rather than fail it.
     */
    private const PAYLOADS = [
        'ELEMENT'   => '<img src=x onerror=alert(1)>',
        'BREAKOUT'  => '"><script>alert(2)</script>',
        'ATTRIBUTE' => "' onmouseover='alert(3)",
    ];

    /**
     * Serialisations that mean the browser built an element out of our payload
     * instead of printing it. Only needles containing '<' belong here: a '<' in
     * text content must always come back as &lt;, so finding one of these is
     * unambiguous.
     *
     * A bare quote is NOT in this list on purpose. e() turns ' into &#039;, but
     * an HTML serialiser is free to write it back as a plain ' inside a text
     * node - it is harmless there - so a substring test on the quote payload
     * reports a breach that did not happen. The quote payload is checked
     * structurally instead, by eventHandlerAttributes().
     */
    private const LIVE_MARKUP = [
        '<img src=x onerror=alert(1)>',
        '<img src="x" onerror="alert(1)">',
        '<script>alert(2)</script>',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        // DetectsAdminExceptionPanel can only see the panel with debug on: the
        // blade is wrapped in @if(... && config('app.debug') == true), so with
        // debug off a dead grid renders as the empty string and a sweep for the
        // marker passes against a broken screen.
        config(['app.debug' => true]);
    }

    /**
     * Only the three HTTP cases need a database. The source-drift guard below
     * reads files, so it must never be skipped for a missing table - that is
     * how a guard silently stops guarding.
     */
    private function requireTables(): void
    {
        foreach ([
            'rooms', 'countries', 'regions', 'region_countries', 'admin_users',
            'admin_roles', 'admin_role_users', 'admin_permissions', 'admin_role_permissions',
        ] as $table) {
            if (! Schema::hasTable($table)) {
                $this->markTestSkipped("required table `{$table}` missing in the test DB.");
            }
        }
    }

    public function test_admin_rooms_grid_escapes_user_controlled_text_exactly_once(): void
    {
        $this->assertGridEscapes('admin', '/admin/rooms');
    }

    public function test_region_portal_rooms_grid_escapes_user_controlled_text_exactly_once(): void
    {
        $this->assertGridEscapes('region', '/region/rooms');
    }

    public function test_country_portal_rooms_grid_escapes_user_controlled_text_exactly_once(): void
    {
        $this->assertGridEscapes('country', '/country/rooms');
    }

    /**
     * The three copies were 97% identical and every divergence found in this
     * controller had been a fix applied to one copy and forgotten in the
     * others - this XSS included. Escaping is not something to re-derive per
     * portal: pin the block, so an edit that touches one copy and skips the
     * other two fails here instead of in a customer's session.
     *
     * Region and Country now share this code through RoomsPortalTrait, so
     * their copy of the block lives in the trait file, not in the
     * controller file - checked twice would just be the same file compared
     * with itself. Admin was not folded into the trait (it diverges too far
     * beyond this block to share it safely) and keeps its own copy.
     */
    public function test_the_escaping_block_is_identical_in_all_three_copies(): void
    {
        $blocks = [];

        foreach ([
            'admin'          => 'Modules/VoiceRooms/Admin/Controllers/RoomController.php',
            'region/country' => 'Modules/VoiceRooms/Admin/Controllers/Concerns/RoomsPortalTrait.php',
        ] as $portal => $relative) {
            $source = @file_get_contents(base_path($relative));

            $this->assertNotFalse($source, $relative . ' is unreadable.');

            $found = preg_match(
                '/\$name = mb_convert_encoding.*?\$name = e\(\$name\);/s',
                str_replace("\r\n", "\n", $source),
                $matched
            );

            $this->assertSame(
                1,
                $found,
                $portal . ' (' . $relative . ') no longer contains the canonical '
                . 'sanitise-truncate-escape block for room_name.'
            );

            $blocks[$portal] = preg_replace('/[ \t]+/', ' ', $matched[0]);
        }

        $this->assertSame(
            $blocks['admin'],
            $blocks['region/country'],
            'The region/country escaping block (RoomsPortalTrait) drifted from the admin copy.'
        );
    }

    // ---- assertions --------------------------------------------------------

    private function assertGridEscapes(string $portal, string $path): void
    {
        $this->requireTables();

        $countryId = $this->insertCountry();
        [$markers, $ownerMarker] = $this->seedRoomsWithPayloads($countryId);

        $this->login($portal, $countryId);

        $response = $this->get($path);
        $body     = (string) $response->getContent();

        $this->assertSame(200, $response->getStatusCode(), $path . ' did not answer 200.');
        $this->assertNoAdminExceptionPanel($response, $path);

        // The rows have to be on the page. On an empty grid no display()
        // callback runs at all and every assertion below would pass on nothing.
        foreach ($markers as $marker) {
            $this->assertStringContainsString(
                $marker,
                $body,
                $path . ': a seeded room never reached the page, so the room_name '
                . 'callback never ran and this test proves nothing.'
            );
        }

        $this->assertStringContainsString(
            $ownerMarker,
            $body,
            $path . ': the owner card never rendered, so users.name was not exercised.'
        );

        // 1. Nothing a user typed may come back as markup.
        foreach (self::LIVE_MARKUP as $markup) {
            $this->assertStringNotContainsString(
                $markup,
                $body,
                $path . ' rendered user-controlled text as live markup (' . $markup . '). '
                . 'rooms.room_name and users.name are set from the app, so this executes in '
                . 'the session of whoever opens the grid.'
            );
        }

        // 1b. Structural check, which is what actually matters: after the
        //     browser has parsed the page, no element may carry an event
        //     handler attribute we planted. This catches the quote payload,
        //     which cannot be tested by substring (see LIVE_MARKUP).
        $this->assertSame(
            [],
            $this->eventHandlerAttributes($body),
            $path . ' produced DOM elements carrying attacker-supplied event handlers. '
            . 'A value from rooms.room_name or users.name escaped its text node and '
            . 'became markup.'
        );

        // 2. It must still be shown - escaped, not dropped.
        $this->assertStringContainsString(
            '&lt;img src=x onerror=alert(1)&gt;',
            $body,
            $path . ' does not show the room name escaped: the value was dropped or '
            . 'mangled instead of escaped.'
        );

        // 3. And escaped once only - "&amp;lt;" is the double-escaped form.
        $this->assertStringNotContainsString(
            '&amp;lt;img',
            $body,
            $path . ' escaped the room name twice: a room called "A & B" reaches the page '
            . 'as "A &amp;amp; B". Escape once, after truncating.'
        );
    }

    /**
     * Parse the response the way a browser would and return every on* attribute
     * whose value carries one of our payload calls.
     *
     * Substring matching cannot answer "did this become an attribute or is it
     * just text", because the serialiser is free to leave a quote bare inside a
     * text node. Parsing can: an attribute node exists only if the parser built
     * one.
     *
     * @return list<string> "tag@attribute=value" for each hit
     */
    private function eventHandlerAttributes(string $body): array
    {
        $document = new \DOMDocument();

        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8">' . $body, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $found = [];

        foreach ((new \DOMXPath($document))->query('//@*') as $attribute) {
            /** @var \DOMAttr $attribute */
            if (! str_starts_with(strtolower($attribute->name), 'on')) {
                continue;
            }

            if (! preg_match('/alert\(\d\)/', $attribute->value)) {
                continue;
            }

            $found[] = $attribute->ownerElement->nodeName . '@' . $attribute->name
                . '=' . $attribute->value;
        }

        sort($found);

        return $found;
    }

    // ---- fixtures ----------------------------------------------------------

    private function insertCountry(): int
    {
        return (int) DB::table('countries')->insertGetId([
            'name'       => 'XSS-' . uniqid(),
            'e_name'     => 'XSSE-' . uniqid(),
            'status'     => '1',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * One room per payload - so none is truncated - all owned by a user whose
     * own name carries a payload too, because the owner card is a second
     * user-controlled string rendered on the same row.
     *
     * @return array{0:list<string>,1:string}
     */
    private function seedRoomsWithPayloads(int $countryId): array
    {
        $suffix      = strtoupper(substr(md5(uniqid('', true)), 0, 8));
        $ownerMarker = 'XSSOWNER' . $suffix;

        $owner = User::factory()->create([
            'name' => self::PAYLOADS['ELEMENT'] . $ownerMarker,
        ]);

        // users.uid is UNIQUE; derive it from the row key so repeat runs cannot
        // collide on 1062. country_id goes through the query builder because
        // both portal grids scope on it and it is not in the model's fillable.
        DB::table('users')->where('id', $owner->id)->update([
            'uid'       => 970000000 + $owner->id,
            'country_id' => $countryId,
        ]);

        $markers = [];

        foreach (self::PAYLOADS as $label => $payload) {
            $marker    = 'XSS' . $label . $suffix;
            $markers[] = $marker;

            DB::table('rooms')->insert([
                'numid'       => (string) random_int(100000000, 999999999),
                'uid'         => $owner->id,
                'room_status' => '1',
                'room_name'   => $payload . $marker,
                'type'        => 'audio',
                'microphone'  => (string) $owner->id,
                'max_admin'   => 5,
                'session'     => 0,
                'hour_hot'    => 0,
                'created_at'  => now(),
                'updated_at'  => now(),
            ]);
        }

        return [$markers, $ownerMarker];
    }

    private function login(string $portal, int $countryId): void
    {
        $suffix  = uniqid();
        $isAdmin = $portal === 'admin';

        $adminId = DB::table('admin_users')->insertGetId([
            'email'   => 'xss-' . $portal . '-' . $suffix,
            'password'   => bcrypt('x'),
            'name'       => 'XSS-' . strtoupper($portal),
            'type'       => $isAdmin ? 'employee' : $portal,
            'country_id' => $isAdmin ? null : $countryId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $roleId = $isAdmin
            ? $this->adminRoleId('administrator')
            : $this->adminRoleId('xss-' . $portal . '-' . $suffix, ['name' => 'XSS ' . $portal]);

        DB::table('admin_role_users')->insert([
            'role_id'    => $roleId,
            'user_id'    => $adminId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if ($isAdmin) {
            // The /admin group carries laravel-admin's route permission
            // middleware, whose denial path ends in `exit;`
            // (vendor/encore/laravel-admin/src/Middleware/Pjax.php:54-56): the
            // process dies mid-test, PHPUnit prints no verdict and the exit
            // status is 0, which reads as a pass. The portal groups list their
            // middleware explicitly and do not include it.
            $permissionId = DB::table('admin_permissions')->insertGetId([
                'name'        => 'All permission ' . $suffix,
                'slug'        => '*-' . $suffix,
                'http_method' => '',
                'http_path'   => '*',
                'created_at'  => now(),
                'updated_at'  => now(),
            ]);

            DB::table('admin_role_permissions')->insert([
                'role_id'       => $roleId,
                'permission_id' => $permissionId,
                'created_at'    => now(),
                'updated_at'    => now(),
            ]);
        } else {
            foreach (['browse-rooms', 'show-rooms'] as $slug) {
                DB::table('admin_role_permissions')->insert([
                    'role_id'       => $roleId,
                    'permission_id' => $this->permissionId($slug),
                    'created_at'    => now(),
                    'updated_at'    => now(),
                ]);
            }

            if ($portal === 'region') {
                $regionId = DB::table('regions')->insertGetId([
                    'name'       => 'XSS-REGION-' . $suffix,
                    'manager_id' => $adminId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                DB::table('region_countries')->insert([
                    'region_id'  => $regionId,
                    'country_id' => $countryId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        $this->actingAs(Admin::find($adminId), 'admin');
    }

    /** admin_permissions.slug is UNIQUE and the seeder ships these; reuse, insert only if absent. */
    private function permissionId(string $slug): int
    {
        $existing = DB::table('admin_permissions')->where('slug', $slug)->value('id');

        if ($existing) {
            return (int) $existing;
        }

        return (int) DB::table('admin_permissions')->insertGetId([
            'name'        => $slug,
            'slug'        => $slug,
            'http_method' => '',
            'http_path'   => '',
            'created_at'  => now(),
            'updated_at'  => now(),
        ]);
    }
}

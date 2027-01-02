<?php

declare(strict_types=1);

namespace Modules\Family\Tests\Feature;

use Tests\TestCase;

/**
 * The families know no room: the family page lists members and requests only; the rooms of the members, the
 * room card of the enter answer and the profile-rooms keys belong to the rooms, who bring them when they are installed.
 */
final class FamilyKnowsNoRoomTest extends TestCase
{
    public function test_no_file_of_the_families_names_a_room(): void
    {
        $hits = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path('Modules/Family'), \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            $path = str_replace('\\', '/', $file->getPathname());
            if (! preg_match('/\.(php|json|md)$/', $path) || preg_match('#/(Replays|Migrations|migrations|public)/|/CHANGELOG\.md$|/signature\.json$|/Database/migrations\.inventory\.json$|/FamilyKnowsNoRoomTest\.php$#', $path)) {
                continue;
            }
            $text = (string) file_get_contents($path);
            if (preg_match_all('/(?<![a-z])rooms?(?![a-z])|\bpk\b|غرف|room_card|getFamilyRooms/iu', $text, $m)) {
                $hits[] = substr($path, strlen(str_replace('\\', '/', base_path())) + 1) . ' : ' . implode(', ', array_unique($m[0]));
            }
        }

        $this->assertSame([], $hits, "words of the rooms in the families' files:\n" . implode("\n", $hits));
    }

    public function test_the_family_page_has_no_rooms_route_and_the_feature_offers_no_room_call(): void
    {
        $this->assertFalse(\Illuminate\Support\Facades\Route::has('families.getFamilyRooms'));
        $uris = array_map(fn ($r) => $r->uri(), iterator_to_array(\Illuminate\Support\Facades\Route::getRoutes()));
        $this->assertNotContains('api/families/getFamilyRooms', $uris);
        $this->assertFalse(\App\Support\FeatureCalls::has('family.room_card'));
    }
}

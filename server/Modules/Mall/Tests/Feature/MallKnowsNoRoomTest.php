<?php

namespace Modules\Mall\Tests\Feature;

use Tests\TestCase;

/**
 * The store does not name the rooms (owner 2026-11-06): no call, slot, scope, payload part, relation or class of the rooms or of the room-boom
 * feature, and no call into the rooms. A feature that needs a service of the store asks for it by a general name and the rooms name themselves
 * when they are installed. Migrations, replays and the changelog are history and are not read; the user_settings column file is a table column, left to the central table cleanup.
 */
class MallKnowsNoRoomTest extends TestCase
{
    private const NAMES = [
        'room_boom', 'roomboom', 'RoomBoom', 'roomBoom', 'room-boom', 'room_boom_ware', 'blocking_reward', 'VoiceRooms', 'voicerooms', 'roomListPacks', 'roomCardPacks', 'room_hidden',
        'default_room_background', 'show_entrance', 'change-room-effect', 'nowRoomOwner', 'ownerRoom', 'room_salary', 'room_target',
        'user_room_eager', 'MicWaveRoomNotifier', 'rooms.set_room_status', 'rooms.frame_to_rooms', 'RoomController', 'RoomUsers',
        'MicWave', 'mic_wave', 'SpeechWave', 'HiddenRoom', 'SeatEffect', 'room-background', 'RecountBackground', 'BackgroundController',
        'store.default_background', 'store.backgrounds', 'store.background_image', 'store.enabled_background_image', 'DeletePackAction',
        'EditPackExpireAction', 'edit-free-users',
    ];

    /**
     * What stays on purpose until the rooms open (a table the rooms' features read, not a call of the store): `backgrounds` is the catalogue of
     * the room backgrounds, declared in feature.json as a grandfathered table. The store has no reader and no writer of it; it is never dropped
     * here. When the rooms open, RoomBackgrounds takes it over with its migrations and the store lists it no more.
     */
    private const DEFERRED = ['backgrounds'];

    public function test_the_deferred_table_is_declared_and_has_no_reader_or_writer_in_the_store(): void
    {
        $root = dirname(__DIR__, 2);
        $manifest = json_decode((string) file_get_contents($root . '/feature.json'), true);
        foreach (self::DEFERRED as $table) {
            $this->assertContains($table, $manifest['slots']['data']['grandfathered'], "{$table} is deferred by name, not forgotten");
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)) as $file) {
                $rel = substr(str_replace(chr(92), '/', $file->getPathname()), strlen(str_replace(chr(92), '/', $root)) + 1);
                if (! str_ends_with($rel, '.php') || preg_match('#^(Database/|Tests/)#', $rel)) {
                    continue;
                }
                $this->assertDoesNotMatchRegularExpression("/['\"`]{$table}['\"`]|DB::table\(['\"]{$table}/", (string) file_get_contents($file->getPathname()), "{$rel} reads or writes {$table}");
            }
        }
    }

    public function test_no_file_of_the_store_names_the_rooms(): void
    {
        $root = dirname(__DIR__, 2);
        $hits = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            $path = str_replace(chr(92), '/', $file->getPathname());
            $rel = substr($path, strlen(str_replace(chr(92), '/', $root)) + 1);
            if (preg_match('#^(Database/(Migrations|Replays)|Tests|CHANGELOG\.md|signature\.json|Database/migrations\.inventory\.json|Database/user-settings-columns\.json)#', $rel)
                || ! preg_match('/\.(php|json|md)$/', $rel)) {
                continue;
            }
            $text = (string) file_get_contents($path);
            foreach (self::NAMES as $name) {
                if (stripos($text, $name) !== false) {
                    $hits[] = "{$rel}: {$name}";
                }
            }
        }

        $this->assertSame([], $hits, "the store names the rooms:\n" . implode("\n", $hits));
    }
}

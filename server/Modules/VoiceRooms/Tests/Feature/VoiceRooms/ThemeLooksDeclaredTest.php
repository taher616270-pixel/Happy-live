<?php

namespace Modules\VoiceRooms\Tests\Feature\VoiceRooms;

use Modules\Themes\Services\DeclaredLooks;
use Tests\TestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * The rooms declare the pages they show in more than one look (slot theme_looks): the manifest is valid for the Themes validator,
 * every point starts with the slug, one default each (the look the rooms already draw), and every label is a key the rooms own in
 * Arabic and English.
 */
#[Group('needs:Themes')]
class ThemeLooksDeclaredTest extends TestCase
{
    private const POINTS = [
        'voice_rooms.home' => ['classic', 'sticky_tabs', 'header_tabs', 'chip_filters', 'mico', 'snapy', 'nuo'],
        'voice_rooms.card' => ['classic', 'flat', 'glass', 'mico', 'snapy'],
        'voice_rooms.header' => ['classic', 'bar_games', 'slim', 'mico', 'snapy', 'nuo'],
        'voice_rooms.controls' => ['classic', 'picture_icons'],
        'voice_rooms.visitors' => ['classic', 'pill'],
        'voice_rooms.room_layout' => ['classic', 'mico'],
        'voice_rooms.top_bar' => ['classic', 'nuo', 'asri', 'naqi', 'zujaji', 'mico', 'snapy'],
        'voice_rooms.comments' => ['classic', 'nuo', 'asri', 'naqi', 'zujaji', 'mico', 'snapy'],
        'voice_rooms.bottom_bar' => ['classic', 'asri', 'naqi', 'zujaji', 'mico', 'snapy'],
        'voice_rooms.header_image' => ['classic', 'header', 'background'],
    ];

    private function manifest(): array
    {
        return json_decode(file_get_contents(module_path('VoiceRooms', 'feature.json')), true, 512, JSON_THROW_ON_ERROR);
    }

    public function test_the_manifest_declares_the_ten_points_with_their_looks_and_the_validator_accepts_it(): void
    {
        $m = $this->manifest();
        $items = $m['slots']['theme_looks'] ?? [];
        $this->assertSame(array_keys(self::POINTS), array_column($items, 'point'));
        foreach ($items as $item) {
            $this->assertSame(self::POINTS[$item['point']], array_column($item['looks'], 'id'), $item['point']);
            $this->assertSame('classic', collect($item['looks'])->firstWhere('default', true)['id'], $item['point'] . ' default is the look the rooms draw today');
        }
        $this->assertSame([], DeclaredLooks::problems($items, $m));
    }

    public function test_the_package_looks_of_a_template_are_preset_only_and_the_choices_of_the_form_are_not(): void
    {
        foreach ([
            'voice_rooms.home' => ['snapy', 'nuo'],
            'voice_rooms.card' => ['snapy'],
            'voice_rooms.header' => ['snapy', 'nuo'],
            'voice_rooms.top_bar' => ['nuo', 'asri', 'naqi', 'zujaji', 'mico', 'snapy'],
            'voice_rooms.comments' => ['nuo', 'asri', 'naqi', 'zujaji', 'mico', 'snapy'],
            'voice_rooms.bottom_bar' => ['asri', 'naqi', 'zujaji', 'mico', 'snapy'],
        ] as $point => $looks) {
            foreach ($looks as $look) {
                $this->assertTrue(DeclaredLooks::isPresetOnly($point, $look), "{$point} = {$look} comes with its template only (the form must not offer it)");
            }
        }
        foreach (['voice_rooms.home' => 'mico', 'voice_rooms.card' => 'flat', 'voice_rooms.header' => 'slim', 'voice_rooms.header_image' => 'header', 'voice_rooms.room_layout' => 'mico'] as $point => $look) {
            $this->assertFalse(DeclaredLooks::isPresetOnly($point, $look), "{$point} = {$look} stays a choice of the form");
        }
    }

    public function test_the_declared_points_are_read_by_the_themes_while_the_feature_is_on(): void
    {
        $all = DeclaredLooks::all();
        foreach (self::POINTS as $point => $ids) {
            $this->assertArrayHasKey($point, $all);
            $this->assertSame('voice_rooms', $all[$point]['feature']);
            $this->assertSame('classic', $all[$point]['default']);
            $this->assertSame($ids, array_keys($all[$point]['looks']));
        }
    }

    public function test_every_label_has_an_arabic_and_an_english_text(): void
    {
        $keys = [];
        foreach ($this->manifest()['slots']['theme_looks'] as $item) {
            $keys[] = $item['label'];
            foreach ($item['looks'] as $look) {
                $keys[] = $look['label'];
            }
        }
        foreach (['ar', 'en'] as $lang) {
            $file = require module_path('VoiceRooms', "Resources/lang/{$lang}/looks.php");
            foreach ($keys as $key) {
                $this->assertStringStartsWith('voice_rooms::looks.', $key);
                $text = $file[substr($key, strlen('voice_rooms::looks.'))] ?? '';
                $this->assertNotSame('', trim($text), "{$lang}: {$key}");
            }
        }
    }
}

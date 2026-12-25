<?php

namespace Modules\VoiceRooms\Tests\Feature\I18n;

use App\Support\I18n\AppBundle;
use App\Support\I18n\TranslationImporter;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * `Mine` is the base key of the bottom «Me» tab («أنا»). The rooms' own tab reads from `My rooms`; no VoiceRooms text may take a base key over.
 */
class MineKeyStaysTheBasesTest extends TestCase
{
    private const MIGRATION = 'Modules/VoiceRooms/Database/Migrations/2026_11_29_150000_give_back_the_arabic_of_the_mine_tab.php';

    private function ar(string $path): array
    {
        return json_decode((string) file_get_contents(base_path($path)), true, 512, JSON_THROW_ON_ERROR);
    }

    public function test_the_rooms_file_does_not_redefine_a_key_of_the_base_with_another_text(): void
    {
        $base = $this->ar('database/i18n/app/ar.json');
        $rooms = $this->ar('Modules/VoiceRooms/Resources/i18n/app/ar.json');

        $clash = array_keys(array_filter($rooms, static fn ($text, $key) => array_key_exists($key, $base) && $base[$key] !== $text, ARRAY_FILTER_USE_BOTH));
        $this->assertSame([], $clash, 'texts of VoiceRooms that change a base key');
        $this->assertSame('غرفي', $rooms['My rooms']);
    }

    public function test_with_the_feature_on_the_arabic_bundle_keeps_the_me_tab_and_has_the_rooms_tab(): void
    {
        DB::beginTransaction();
        try {
            TranslationImporter::forApp()->importAppAssets(database_path('i18n/app'), false, false);
            TranslationImporter::forApp(statusesFile: $this->statusesWithVoiceRooms())->importOwnedAppAssets(false, refresh: false);
            $bundle = AppBundle::build('ar');

            $this->assertSame('أنا', $bundle['Mine'] ?? null, 'the bottom Me tab');
            $this->assertSame('غرفي', $bundle['My rooms'] ?? null, 'the rooms tab of the Naddy Star theme');
        } finally {
            DB::rollBack();
        }
    }

    private function statusesWithVoiceRooms(): string
    {
        $file = tempnam(sys_get_temp_dir(), 'vrst');
        $all = [];
        foreach (glob(base_path('Modules/*'), GLOB_ONLYDIR) as $dir) {
            $all[basename($dir)] = basename($dir) === 'VoiceRooms';
        }
        file_put_contents($file, json_encode($all));

        return $file;
    }

    private function row(string $text, int $origin): int
    {
        $key = DB::table('translation_keys')->insertGetId([
            'kind' => 1, 'namespace' => null, 'group_name' => null, 'key_text' => 'Mine',
            'key_hash' => sha1('mine-fixture|' . uniqid('', true)), 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('translation_values')->insert([
            'key_id' => $key, 'language_code' => 'ar', 'text' => $text, 'origin' => $origin, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $key;
    }

    private function text(int $key): string
    {
        return (string) DB::table('translation_values')->where('key_id', $key)->where('language_code', 'ar')->value('text');
    }

    public function test_the_migration_gives_the_arabic_back_only_to_the_imported_row_and_never_to_a_panel_text(): void
    {
        DB::beginTransaction();
        try {
            $imported = $this->row('غرفي', 1);
            $typed = $this->row('غرفي', 2);
            $other = $this->row('حسابي', 1);

            (require base_path(self::MIGRATION))->up();

            $this->assertSame('أنا', $this->text($imported));
            $this->assertSame('غرفي', $this->text($typed), 'a text typed in the panel was moved');
            $this->assertSame('حسابي', $this->text($other), 'another text was moved');
        } finally {
            DB::rollBack();
        }
    }
}

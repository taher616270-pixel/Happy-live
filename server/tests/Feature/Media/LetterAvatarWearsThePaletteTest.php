<?php

declare(strict_types=1);

namespace Tests\Feature\Media;

use App\Services\LetterAvatarService;
use App\Support\PanelColors;
use App\Support\PanelPalette;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * The picture a person without one gets (the first letter of the name on a coloured square) is drawn in the app's own colours: the
 * background is one of the eight avatar colours of the palette the panel's six colours give, picked by the seed, and the letter is the
 * palette's on_dark ink. config/letter_avatar.php used to carry sixteen colours of its own, and the letter was a fixed white.
 */
final class LetterAvatarWearsThePaletteTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
    }

    /** @return array{0: array<string, string>, 1: \GdImage} the light look of the palette, the stored picture */
    private function drawn(int|string $seed, ?LetterAvatarService $service = null): array
    {
        $path = ($service ?? new LetterAvatarService())->generate('avatars', 'Salim', $seed);
        $this->assertNotNull($path, "no picture for seed $seed");
        $image = imagecreatefromstring(Storage::disk('public')->get($path));
        $this->assertNotFalse($image);

        return [PanelColors::resolved()['light'], $image];
    }

    private function pixel(\GdImage $image, int $x, int $y): string
    {
        $rgb = imagecolorat($image, $x, $y);

        return PanelPalette::hex([($rgb >> 16) & 255, ($rgb >> 8) & 255, $rgb & 255]);
    }

    /** the avatar colour the palette gives a seed: the rule the picture is drawn by */
    private function roleOf(int|string $seed): string
    {
        return 'avatar_initials_' . (crc32((string) $seed) % 8 + 1);
    }

    public function test_the_background_is_the_avatar_colour_of_the_palette_that_the_seed_picks(): void
    {
        $seen = [];
        foreach ([1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 'item-77', 'agency-5'] as $seed) {
            [$light, $image] = $this->drawn($seed);

            $this->assertSame($light[$this->roleOf($seed)], $this->pixel($image, 3, 3), "seed $seed");
            $seen[$light[$this->roleOf($seed)]] = true;
        }

        $this->assertGreaterThan(3, count($seen), 'the seeds spread over the eight colours');
    }

    public function test_the_same_seed_always_gets_the_same_colour(): void
    {
        [, $first] = $this->drawn(41);
        [, $second] = $this->drawn(41);

        $this->assertSame($this->pixel($first, 3, 3), $this->pixel($second, 3, 3));
    }

    public function test_the_letter_is_drawn_in_the_on_dark_ink_of_the_palette_and_not_in_a_fixed_white(): void
    {
        // a dark card gives an ink that is not white: with the default six the ink IS white and a white typed into the code would pass
        foreach (['primary' => '#38BDF8', 'secondary' => '#818CF8', 'background' => '#0F172A', 'card' => '#1E293B', 'text' => '#F1F5F9', 'header' => '#0F172A'] as $role => $hex) {
            DB::table('settings')->updateOrInsert(['key' => PanelColors::key($role)], ['value' => $hex, 'created_at' => now(), 'updated_at' => now()]);
        }
        [$light, $image] = $this->drawn(7);
        $this->assertNotSame('#FFFFFF', $light['on_dark'], 'the premise: this identity has an ink that is not white');

        $inked = 0;
        $white = 0;
        for ($x = 0; $x < 512; $x += 2) {
            for ($y = 0; $y < 512; $y += 2) {
                $pixel = $this->pixel($image, $x, $y);
                $inked += $pixel === $light['on_dark'] ? 1 : 0;
                $white += $pixel === '#FFFFFF' ? 1 : 0;
            }
        }

        $this->assertGreaterThan(500, $inked, 'the body of the letter is the ink');
        $this->assertSame(0, $white, 'no white of the code anywhere in the picture');
    }

    public function test_the_picture_follows_the_six_colours_the_admin_chose(): void
    {
        $seed = null;
        $before = PanelColors::resolved()['light'];
        foreach (['primary' => '#B0267F', 'secondary' => '#0E7490'] as $role => $hex) {
            DB::table('settings')->updateOrInsert(['key' => PanelColors::key($role)], ['value' => $hex, 'created_at' => now(), 'updated_at' => now()]);
        }
        $after = PanelColors::resolved()['light'];
        foreach ([1, 2, 3, 4, 5, 6, 7, 8] as $candidate) {
            if ($before[$this->roleOf($candidate)] !== $after[$this->roleOf($candidate)]) {
                $seed = $candidate;
                break;
            }
        }
        $this->assertNotNull($seed, 'the new identity moves at least one of the avatar colours');

        [, $image] = $this->drawn($seed);

        $this->assertSame($after[$this->roleOf($seed)], $this->pixel($image, 3, 3));
        $this->assertNotSame($before[$this->roleOf($seed)], $this->pixel($image, 3, 3), 'the colour of the old identity is gone');
    }

    public function test_no_colour_of_its_own_is_left_in_the_config_or_the_service(): void
    {
        $this->assertNull(config('letter_avatar.palette'), 'the sixteen colours of the config are gone');
        $this->assertArrayHasKey('excluded_user_ids', config('letter_avatar'), 'the rest of the config is untouched');
        $this->assertDoesNotMatchRegularExpression('/#[0-9A-Fa-f]{3,8}\b/', (string) file_get_contents(config_path('letter_avatar.php')));
        $service = (string) file_get_contents(app_path('Services/LetterAvatarService.php'));
        $this->assertDoesNotMatchRegularExpression('/#[0-9A-Fa-f]{3,8}\b/', $service);
        $this->assertDoesNotMatchRegularExpression('/imagecolorallocate\(\$img,\s*\d+,\s*\d+,\s*\d+\)/', $service, 'no colour typed as numbers either');
    }
}

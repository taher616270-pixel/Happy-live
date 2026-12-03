<?php

namespace Tests\Unit;

use App\Services\LetterAvatarService;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * The owner's rule (2026-10-27): no default profile pictures, the first letter of the name instead. That letter is drawn with
 * two bundled Cairo fonts; the repo once carried them as zero-byte files and a clean-up deleted them (41c4272e8), so every
 * clean install silently drew nothing and logged "no usable font bundled". The fonts are part of the base: they must exist,
 * be real TrueType files, and actually produce a picture for an Arabic and a Latin initial.
 */
class LetterAvatarFontsBundledTest extends TestCase
{
    public function test_both_letter_avatar_fonts_are_real_truetype_files(): void
    {
        foreach (['Cairo-Bold-Arabic.ttf', 'Cairo-Bold-Latin.ttf'] as $file) {
            $path = public_path('fonts/letter-avatar/' . $file);
            $this->assertFileExists($path);
            $this->assertGreaterThan(10_000, filesize($path), "$file is not a real font (zero-byte placeholder?)");
            $this->assertSame("\x00\x01\x00\x00", file_get_contents($path, false, null, 0, 4), "$file is not TrueType");
        }
    }

    public function test_an_arabic_and_a_latin_initial_each_render_a_picture(): void
    {
        Storage::fake('public');
        $service = new LetterAvatarService();

        foreach (['سليم' => 1, 'Salim' => 2] as $name => $seed) {
            $path = $service->generate('avatars', $name, $seed);
            $this->assertNotNull($path, "no picture for '$name'");
            $this->assertStringEndsWith('.png', $path);
            Storage::disk('public')->assertExists($path);
            $this->assertSame("\x89PNG", substr(Storage::disk('public')->get($path), 0, 4));
        }
    }
}

<?php

namespace Tests\Unit\Support;

use PHPUnit\Framework\TestCase;
use Tests\Support\UploadNameScanner;

/**
 * A file the admin uploads goes to a new name every time and the row keeps the new path, so the app sees a new link and fetches it (no version
 * map, no "did it change" call). Two things break that and are held to a per-file ceiling that may only go down: a store call with a literal
 * file name, and the literal fixed paths of the coin/diamond pictures (the wallet's coin_image_url is the way to read them). A new file starts at zero.
 */
class UploadNamesRatchetTest extends TestCase
{
    private function baseline(): array
    {
        return json_decode((string) file_get_contents(dirname(__DIR__, 2) . '/baselines/upload-names-ratchet.json'), true);
    }

    /** @dataProvider kinds */
    public function test_no_file_goes_above_its_ceiling_and_a_new_file_has_none(string $kind): void
    {
        $allowed = $this->baseline()[$kind]['files'];
        $over = [];
        foreach (UploadNameScanner::measure()[$kind] as $file => $count) {
            if ($count > ($allowed[$file] ?? 0)) {
                $over[] = "{$file}: {$count} (ceiling " . ($allowed[$file] ?? 0) . ')';
            }
        }
        $this->assertSame([], $over, "{$kind}: an upload from the panel must get a new name every time (MediaUploader::storedName / MediaFileService::upload), and the coin picture is read through wallet.coin_image_url");
    }

    public static function kinds(): array
    {
        return ['fixed_write' => ['fixed_write'], 'coin_path' => ['coin_path']];
    }

    #[\PHPUnit\Framework\Attributes\Group('monorepo')]
    public function test_the_ceilings_are_not_stale_so_they_come_down_with_the_code(): void
    {
        $measured = UploadNameScanner::measure();
        foreach (['fixed_write', 'coin_path'] as $kind) {
            $stale = [];
            foreach ($this->baseline()[$kind]['files'] as $file => $ceiling) {
                if (($measured[$kind][$file] ?? 0) < $ceiling) {
                    $stale[] = $file;
                }
            }
            $this->assertSame([], $stale, "{$kind}: the code got cleaner, lower the ceiling: php tests/Support/upload_names_baseline.php");
        }
    }

    public function test_the_totals_of_the_baseline_are_the_sum_of_its_files(): void
    {
        foreach (['fixed_write', 'coin_path'] as $kind) {
            $b = $this->baseline()[$kind];
            $this->assertSame(array_sum($b['files']), $b['total'], $kind);
        }
    }

    public function test_the_scanner_knows_every_extension_the_uploads_allow(): void
    {
        $allowed = (new \ReflectionClassConstant(\App\Support\UploadObjectName::class, 'ALLOWED_EXTENSIONS'))->getValue();
        $this->assertSame([], array_values(array_diff($allowed, UploadNameScanner::EXTENSIONS)));
    }

    /** @dataProvider brokenShapes */
    public function test_the_scanner_sees_each_broken_shape(string $source, int $fixed, int $coin): void
    {
        $this->assertSame(['fixed_write' => $fixed, 'coin_path' => $coin], UploadNameScanner::scanSource($source));
    }

    public static function brokenShapes(): array
    {
        return [
            'storeAs literal' => ['$file->storeAs(\'brand\', \'logo.png\', \'public\');', 1, 0],
            'disk put literal, double quotes' => ['Storage::disk(\'public\')->put("images/app-logo.webp", $bytes);', 1, 0],
            'static Storage::put' => ['Storage::put(\'files/a.png\', $b);', 1, 0],
            'putBytes' => ['MediaFileService::putBytes(\'files/coin.png\', $b);', 1, 1],
            'interpolated folder, literal name' => ['$disk->put("{$dir}/logo.png", $b);', 1, 0],
            'move' => ['$file->move($dir, \'banner.jpg\');', 1, 0],
            'copy' => ['$disk->copy($from, \'brand/logo.svga\');', 1, 0],
            'putFileAs' => ['$disk->putFileAs(\'brand\', $file, \'logo.mp4\');', 1, 0],
            'storePubliclyAs' => ['$file->storePubliclyAs(\'brand\', \'logo.avif\');', 1, 0],
            'a call over several lines' => ["\$file->storeAs(\n    'brand',\n    'logo.png',\n    'public'\n);", 1, 0],
            'an extension the uploads allow' => ['$d->put(\'x/a.m4a\', $b);', 1, 0],
            'coin webp' => ['$x = asset(\'images/coin.webp\');', 0, 1],
            'coin svg' => ['$x = "coin.svg";', 0, 1],
            'diamond' => ['$x = getImagePath(\'user_diamond.png\');', 0, 1],
            'a url with two slashes is not a comment' => ['$u = \'https://x.test/a\'; $z = \'coin.png\';', 0, 1],
            'coin jpg' =>['$x = asset(\'images/coin.jpg\');', 0, 1],
        ];
    }

    /** @dataProvider goodShapes */
    public function test_the_scanner_leaves_the_good_shapes_alone(string $source): void
    {
        $this->assertSame(['fixed_write' => 0, 'coin_path' => 0], UploadNameScanner::scanSource($source));
    }

    public static function goodShapes(): array
    {
        return [
            'generated name' => ['$file->storeAs(self::FOLDER, $name . \'.\' . $type, $disk);'],
            'generated stem, literal extension' => ['$disk->put("images/{$name}.png", $bytes);'],
            'variable path' => ['$disk->put($path, $bytes);'],
            'concatenated extension' => ['MediaFileService::putBytes(self::FOLDER . \'/\' . $name . \'.json\', $json, $disk);'],
            'line comment' => ['// $file->storeAs(\'brand\', \'logo.png\');'],
            'trailing comment' => ['$disk->put($path, $b); // $file->storeAs(\'brand\', \'logo.png\')'],
            'block comment' => ["/*\n \$file->storeAs('brand', 'logo.png');\n coin.png\n*/"],
            'docblock coin' => ["/**\n * 'coin.png'\n */"],
            'blade comment' => ["{{-- \$x = asset('images/coin.png') --}}"],
            'html comment' => ['<!-- <img src="images/coin.png"> -->'],
        ];
    }
}

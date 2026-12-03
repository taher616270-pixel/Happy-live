<?php

namespace Tests\Support;

/**
 * Counts, per file, two things that make a stored picture keep its address when the admin replaces it:
 *
 *  - fixed_write: a store call (storeAs, storePubliclyAs, putFileAs, putFile, putBytes, ->put, Storage::put, ->move, ->copy, copy(), rename(),
 *    file_put_contents) whose statement, over as many lines as it takes, carries a literal file name ('logo.png', "{$dir}/logo.png"). An
 *    upload from the panel goes to a NEW name every time (MediaUploader::storedName, the hash of MediaFileService::upload, a random
 *    suffix), so the app, which keeps a file by its link, fetches the new one and lets the old link fall out of its cache; a name that is
 *    the same after a replace never reaches the phone. "{$name}.png" (a generated stem, a literal extension) is not a fixed name.
 *  - coin_path: the literal fixed paths of the currency pictures (coin, gold_coin_icon, user_diamond, diamond; png, jpg, webp or svg; any
 *    folder). The coin picture the admin uploads has its own settings key; code reads it through the wallet's coin_image_url, not through
 *    a name that never changes.
 *
 * Comments (// and # lines and trailing, block, blade and html comments) are not counted. Standalone: the baseline script
 * tests/Support/upload_names_baseline.php uses it.
 */
final class UploadNameScanner
{
    private const STORE_CALL = '/(?:storeAs|storePubliclyAs|putFileAs|putFile|putBytes|->put|Storage::put|->move|->copy|\bcopy|\brename|file_put_contents)\s*\(/';

    /** the extensions a stored picture, clip, sound or animation can have: a superset of UploadObjectName::ALLOWED_EXTENSIONS */
    public const EXTENSIONS = ['png', 'jpg', 'jpeg', 'gif', 'webp', 'svg', 'svga', 'avif', 'bmp', 'heic', 'ico', 'mp4', 'mov', 'webm', 'm4v', 'mp3', 'wav', 'm4a', 'aac', 'ogg', 'pdf', 'json', 'zip', 'pag', 'vap', 'lottie'];

    private const COIN_STEMS = 'coin|gold_coin_icon|user_diamond|diamond';

    /** @return array{fixed_write:int, coin_path:int} */
    public static function scanSource(string $source): array
    {
        $source = self::withoutComments($source);
        $found = ['fixed_write' => 0, 'coin_path' => 0];

        $literal = '~[\'"](?:[^\'"]*/)?[A-Za-z0-9_\-]+\.(?:' . implode('|', self::EXTENSIONS) . ')[\'"]~i';
        $offset = 0;
        while (preg_match(self::STORE_CALL, $source, $m, PREG_OFFSET_CAPTURE, $offset)) {
            $start = $m[0][1];
            $end = strpos($source, ';', $start);
            $statement = substr($source, $start, ($end === false ? 600 : min($end - $start, 600)));
            if (preg_match($literal, $statement)) {
                $found['fixed_write']++;
            }
            $offset = $start + strlen($m[0][0]);
        }

        $found['coin_path'] = (int) preg_match_all('#[\'"](?:[\w\-/]*/)?(?:' . self::COIN_STEMS . ')\.(?:png|jpe?g|webp|svg)[\'"]#i', $source);

        return $found;
    }

    private static function withoutComments(string $source): string
    {
        $source = preg_replace(['~/\*.*?\*/~s', '~\{\{--.*?--\}\}~s', '~<!--.*?-->~s'], ' ', $source) ?? $source;
        $lines = [];
        foreach (preg_split('/\R/', $source) ?: [] as $line) {
            $line = preg_replace('~(?:^|(?<=[;\s{}()]))//.*$~', '', $line) ?? $line;
            $lines[] = str_starts_with(ltrim($line), '#') ? '' : $line;
        }

        return implode("\n", $lines);
    }

    public static function root(): string
    {
        return dirname(__DIR__, 2);
    }

    /** @return array{fixed_write: array<string,int>, coin_path: array<string,int>} repo-relative file => count */
    public static function measure(): array
    {
        $out = ['fixed_write' => [], 'coin_path' => []];
        $root = str_replace(chr(92), '/', self::root());
        foreach (['app', 'Modules', 'resources', 'routes', 'config', 'database'] as $dir) {
            $base = self::root() . '/' . $dir;
            if (! is_dir($base)) {
                continue;
            }
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($base, \FilesystemIterator::SKIP_DOTS)) as $file) {
                $rel = substr(str_replace(chr(92), '/', $file->getPathname()), strlen($root) + 1);
                if (! str_ends_with($rel, '.php') || preg_match('#/(Tests|tests|node_modules|lang)/#', '/' . $rel)) {
                    continue;
                }
                $counts = self::scanSource((string) file_get_contents($file->getPathname()));
                foreach ($counts as $kind => $n) {
                    if ($n > 0) {
                        $out[$kind][$rel] = $n;
                    }
                }
            }
        }
        ksort($out['fixed_write']);
        ksort($out['coin_path']);

        return $out;
    }
}

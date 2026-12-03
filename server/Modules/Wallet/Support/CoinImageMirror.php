<?php

declare(strict_types=1);

namespace Modules\Wallet\Support;

use App\Helpers\Common;
use Illuminate\Support\Facades\Storage;

/**
 * The coin picture of the application (setting `coin_image`, saved from the wallet's tab of the settings page). Besides persisting the
 * setting, the bytes are mirrored to the two canonical storage paths every API resource and report already references relative to
 * getDriverUrl() (`coin.png` + `custom_image/gold_coin_icon.png`), so the coin icon lights up app-wide without touching each resource.
 */
final class CoinImageMirror
{
    public const KEY = 'coin_image';
    public const DIAMOND_KEY = 'user_diamond_image';

    /** the canonical storage path of the coin: what every picture of a coin names (a prize that is coins, a report row), so the admin's image reaches them all */
    public const COIN_PATH = 'coin.png';

    /** setting key => the canonical storage paths its bytes are mirrored to */
    public const MIRRORS = [
        self::KEY => [self::COIN_PATH, 'custom_image/gold_coin_icon.png'],
        self::DIAMOND_KEY => ['user_diamond.png'],
    ];

    /** the coin the wallet ships (a file of the application, served by PublicAssetPaths), what a server where nobody uploaded a coin shows */
    public const DEFAULT_PATH = 'images/coin.png';

    /**
     * The stored picture path of the coin NOW: the admin's image (COIN_PATH on the media disk) when one was uploaded, else the shipped
     * default. A prize or a report that names a coin names this, so no server answers a coin with a 404. Asked once per request.
     */
    public static function path(): string
    {
        $cached = request()->attributes->get('wallet.coin_image_path');
        if (is_string($cached)) {
            return $cached;
        }
        $uploaded = false;
        try {
            $uploaded = Storage::disk(Common::webDisk())->exists(self::COIN_PATH);
        } catch (\Throwable) {
            // an unreachable disk shows the shipped default, not an error page
        }
        $path = $uploaded ? self::COIN_PATH : self::DEFAULT_PATH;
        request()->attributes->set('wallet.coin_image_path', $path);

        return $path;
    }

    /** The ONE address of the coin picture for a page (the panel, a webview): the address of {@see path()}. */
    public static function url(): string
    {
        return (string) getImagePath(self::path());
    }

    /** @param array<string, mixed> $data the settings page's posted data, its files already stored (the value of a file field is its path) */
    public static function onSave(array $data): void
    {
        foreach (self::MIRRORS as $key => $canonicalPaths) {
            self::mirror($key, $canonicalPaths, $data);
        }
    }

    /** @param list<string> $canonicalPaths */
    private static function mirror(string $key, array $canonicalPaths, array $data): void
    {
        if (! request()->hasFile($key) || ! is_string($data[$key] ?? null)) {
            return;
        }
        $coinPath = $data[$key];
        // Read back from the SAME disk Common::upload() wrote to, not the
        // default one. On a white-label deploy whose default disk has no
        // `url`, webDisk() is 'public' while the default is 'local' — the
        // bytes were never on 'local', get() returned null, and put() threw
        // a TypeError five frames deep in flysystem, surfacing as a bare
        // 500 on every coin-image save (measured on the demo).
        $disk = Storage::disk(Common::webDisk());
        $coinBytes = $disk->get($coinPath);
        if ($coinBytes === null) {
            throw new \RuntimeException(sprintf(
                'Currency image was uploaded but could not be read back: disk [%s], path [%s].',
                Common::webDisk(),
                $coinPath
            ));
        }
        foreach ($canonicalPaths as $canonical) {
            $disk->put($canonical, $coinBytes);
        }
    }
}

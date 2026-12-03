<?php

namespace App\Admin\Controllers;

use App\Admin\Support\Pwa;
use App\Http\Controllers\Controller;
use App\Services\SettingsService;
use App\Support\PanelColors;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

/**
 * The panel's web manifest and its install icons (see App\Admin\Support\Pwa). Both are public: they hold the brand name, its logo and two colours (the app's primary and page colours), the
 * same things the login page already shows.
 */
class PwaController extends Controller
{
    /** the favicon, else the logo: the stored path of the picture the icons are made from */
    private static function source(): ?string
    {
        foreach (['app_fav_icon', 'app_logo'] as $key) {
            $value = SettingsService::getSettingValue($key);
            if (is_string($value) && trim($value) !== '' && ! str_contains($value, '..')) {
                return trim($value);
            }
        }

        return null;
    }

    public static function hasIcon(): bool
    {
        return self::source() !== null;
    }

    public function manifest(): JsonResponse
    {
        $locale = app()->getLocale();
        $home = (string) (parse_url(admin_url('/'), PHP_URL_PATH) ?: '/admin');

        $icons = [];
        foreach (Pwa::SIZES as $size) {
            $icons[(string) $size] = route('pwa.icon', ['size' => $size], false);
        }

        $look = PanelColors::resolved()['light'];

        $manifest = Pwa::manifest(
            (string) SettingsService::brandName($locale),
            $home,
            self::source() !== null,
            $icons,
            asset('images/brand-placeholder.svg'),
            $look['primary'],
            $look['background'],
            $locale,
            isRtl() ? 'rtl' : 'ltr',
        );

        return response()->json($manifest, 200, ['Content-Type' => 'application/manifest+json'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public function icon(int $size): Response|RedirectResponse
    {
        abort_unless(in_array($size, Pwa::SIZES, true), 404);

        $path = self::source();
        abort_if($path === null, 404);

        $png = Cache::remember('pwa-icon:' . $size . ':' . md5($path), 3600, function () use ($path, $size): ?string {
            try {
                $bytes = Storage::disk((string) config('filesystems.default'))->get($path);
            } catch (\Throwable) {
                return null;
            }

            return is_string($bytes) ? Pwa::square($bytes, $size) : null;
        });

        if ($png === null) {
            return redirect()->away((string) getImagePath($path));
        }

        return response($png, 200, ['Content-Type' => 'image/png', 'Cache-Control' => 'public, max-age=3600']);
    }
}

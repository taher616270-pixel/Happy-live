<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Helpers\Common;
use Illuminate\Support\Facades\Cache;

class ColorController extends Controller
{
    /** TTL for the assembled colors blob (seconds). */
    private const BLOB_TTL = 3600;

    /** The colours of the light and the dark look, by role (PanelColors::resolved). */
    private array $palette = [];

    /** The colour keys older app builds read, taken from the light look. */
    private array $legacy = [];

    /** The colour a legacy key carries: always a valid hex (PanelColors judges every stored value). */
    private function colorSetting(string $key): string
    {
        return $this->legacy[$key];
    }

    /**
     * Solid ColorToken sibling ({key}_grad shape kept for the app contract): {type:'solid', colors:['#RRGGBB']}.
     */
    private function colorToken(string $key): array
    {
        return [
            'type'   => 'solid',
            'colors' => [$this->colorSetting($key)],
        ];
    }

    /**
     * GET /api/colors  (and its backward-compatible alias GET /api/colors/v2).
     *
     * One action serves both paths: `colors` is the canonical endpoint, and
     * `colors/v2` only exists because shipped app builds hardcode that path
     * (end_points.dart: `$baseURL/colors/v2`). Drop the alias route once every
     * published build calls `colors` and the deprecation window has passed.
     */
    public function index()
    {
        // Single versioned, lock-coalesced blob. The whole colors payload is
        // cached under one key carrying the theme version (colors_updated_at,
        // bumped by SettingObserver on any theme save) — invalidation is by
        // version change, never a 30-key forget storm (cache-first + version
        // invalidation). A panel save changes the version → a new key → the old
        // blob ages out by TTL on its own.
        $version = (string) (settings()->get('colors_updated_at') ?? '0');
        // What a feature's nav-icon rule depends on is part of the key, not just the payload: toggling it does NOT bump
        // colors_updated_at, so without this the bar would keep the old icon for up to a full TTL.
        $cacheKey = 'colors_payload_v' . $version . \App\Support\NavIconRules::cacheKeyPart();

        $data = Cache::get($cacheKey);
        if ($data !== null) {
            return Common::apiResponse(true, '', $data, 200);
        }

        // Coalesce the thundering herd: exactly one request rebuilds the blob
        // (a single whereIn->pluck), the rest wait up to a few seconds for that
        // result instead of all hammering the DB with cold fan-out queries.
        $lock = Cache::lock($cacheKey . '_lock', 10);
        try {
            $data = $lock->block(5, function () use ($cacheKey) {
                // Double-check: the winner may have already filled it while we waited.
                $cached = Cache::get($cacheKey);
                if ($cached !== null) {
                    return $cached;
                }
                $built = $this->buildPayload();
                Cache::put($cacheKey, $built, self::BLOB_TTL);
                return $built;
            });
        } catch (\Illuminate\Contracts\Cache\LockTimeoutException $e) {
            // Could not acquire/serve within the window: build directly so the
            // request still succeeds (degrades to the old behavior for THIS
            // request only, never a 500).
            $data = $this->buildPayload();
            Cache::put($cacheKey, $data, self::BLOB_TTL);
        } finally {
            optional($lock)->release();
        }

        return Common::apiResponse(true, '', $data, 200);
    }

    /**
     * Assemble the full colors payload: the panel's palette (PanelColors) in both looks, the legacy colour keys derived from the
     * light look, and the nav icons read from the app icons.
     */
    private function buildPayload(): array
    {
        $this->palette = \App\Support\PanelColors::resolved();
        $this->legacy = \App\Support\PanelColors::legacy($this->palette);

        // Solid regions: the body is the light page colour, the nav the light bottom-bar colour. Shape kept identical for the app contract.
        $bodyRegion = [
            'type'      => 'color',
            'colors'    => [$this->palette['light']['background']],
            'image'     => '',
            'direction' => 'vertical',
            'reverse'   => false,
        ];
        $navRegion = [
            'type'      => 'color',
            'colors'    => [$this->colorSetting('bottom_nav_bottom_color')],
            'image'     => '',
            'direction' => 'vertical',
            'reverse'   => false,
        ];

        return [
            // The whole palette, every role in both looks (contract: _ops/certificate/panel-colors-contract.md).
            'palette' => [
                'version' => (string) (settings()->get('colors_updated_at') ?? '0'),
                'light' => $this->palette['light'],
                'dark' => $this->palette['dark'],
            ],
            "primary_color" => $this->colorSetting('app_primary_color'),
            "secondary_color" => $this->colorSetting('app_secondary_color'),
            // Legacy single-value background field — always a safe solid color.
            "background" => [
                "value" => $bodyRegion['colors'][0],
                "type" => 'color',
            ],
            "regions" => [
                "body" => $bodyRegion,
                "nav"  => $navRegion,
            ],
            "nav_icons" => $this->navIcons(),
            "bottom_nav" => [
                "bottom_color" => $this->colorSetting('bottom_nav_bottom_color'),
                "active_color" => $this->colorSetting('bottom_nav_active_color'),
                "inactive_color" => $this->colorSetting('bottom_nav_inactive_color'),
            ],
            "text_header_color" => $this->colorSetting('text_header_color'),
            "button_text_color" => $this->colorSetting('button_text_color'),
            "text_primary_color" => $this->colorSetting('text_primary_color'),
            "text_secondary_color" => $this->colorSetting('text_secondary_color'),
            "icon_color" => $this->colorSetting('icon_color'),
            "card_color" => $this->colorSetting('card_color'),

            // ColorToken siblings kept for the app contract — always solid,
            // derived from the same fixed defaults as the flat strings above.
            "app_primary_color_grad"   => $this->colorToken('app_primary_color'),
            "text_header_color_grad"   => $this->colorToken('text_header_color'),
            "button_text_color_grad"   => $this->colorToken('button_text_color'),
            "text_primary_color_grad"  => $this->colorToken('text_primary_color'),
            "text_secondary_color_grad" => $this->colorToken('text_secondary_color'),
            "icon_color_grad"          => $this->colorToken('icon_color'),
            "card_color_grad"          => $this->colorToken('card_color'),
        ];
    }

    /**
     * The bottom-nav slots, each as {active, inactive} full URLs ('' when
     * unset). The order is a CONTRACT with the app, which indexes into it:
     * the slots are positional, 1..7 in the order the panel names them, and
     * the app reads them by index. Later slots are APPENDED, never inserted:
     * shipped builds read the first indices only and ignore the tail.
     *
     * The pictures are the app icons the admin uploaded (App\Support\AppIcons: base.nav.slot_N.active / .inactive); the newer apps read those
     * by name from /config/settings, this list stays for the builds that read the bar from here. A feature that re-uses a slot while it is
     * installed does it through NavIconRules, after the slots are resolved.
     */
    private function navIcons(): array
    {
        $uploads = \App\Support\AppIcons::urls();
        $icons = [];
        for ($i = 1; $i <= 7; $i++) {
            $icons[] = [
                'active'   => $uploads["base.nav.slot_$i.active"] ?? '',
                'inactive' => $uploads["base.nav.slot_$i.inactive"] ?? '',
            ];
        }

        // a feature may rewrite a slot while it is installed (see NavIconRules)
        return \App\Support\NavIconRules::apply($icons);
    }
}

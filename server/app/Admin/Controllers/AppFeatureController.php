<?php

namespace App\Admin\Controllers;


use App\Services\SettingsService;
use Encore\Admin\Auth\Permission;
use Encore\Admin\Facades\Admin;
use App\Models\AppFeature;
use App\Admin\Controllers\MainController;
use Encore\Admin\Layout\Content;
use Illuminate\Http\Request;

class AppFeatureController extends MainController
{
    public $permission_name = 'app-feature';

    // The cards of this page are the features' own (App\Support\FeatureRegistrations, registered from each feature's provider):
    //  - settingSwitches: a settings key the mobile app reads (VersionController::getSettingsArray); with a linked app_features row (linkedFeatures)
    //    it is ONE card whose toggle flips both layers in the same request (storage stays split, the merge is UX only);
    //  - aggregates: several app_features rows shown as one card whose toggle flips them all;
    //  - cardImages: packaged card art (public/images/app_features/*.svg) for a row whose image column is empty; an owner-uploaded image wins.
    // A server without a feature has no card for it.

    /**
     * Title for current resource.
     *
     * @var string
     */
    protected $title = 'AppFeature';

    /**
     * Card art URL. Packaged assets live under public/images/app_features and
     * are referenced by that literal prefix — served via asset() so they work
     * on every install (no bucket dependency). Anything else is an
     * owner-uploaded path on the default media disk (getImagePath ⇒ GCS/APP_URL).
     */
    private static function resolveImageUrl(?string $path): ?string
    {
        if ($path === null || trim($path) === '') {
            return null;
        }

        return str_starts_with($path, 'images/app_features/')
            ? asset($path)
            : getImagePath($path);
    }

    /**
     * Unified features page: cards ARE the index — one
     * grid, one card per feature. Settings switches and app_features flags
     * sit side by side; features stored in both layers (LINKED_FEATURES)
     * render a single card whose toggle flips both, and grouped rows
     * (AGGREGATE_FEATURES) render a single card whose toggle flips them all.
     */
    public function index(Content $content)
    {
        $features = AppFeature::orderBy('id')->get()->keyBy('slug');

        // per-key reads through
        // SettingsService (same bare cache keys - none of SETTING_SWITCHES is
        // guarded/spoof-protected); only a key with a real row is set, matching
        // pluck('value', 'key')'s own missing-row-is-absent shape that the
        // isset() check below depends on.
        $values = [];
        foreach (array_keys(\App\Support\FeatureRegistrations::settingSwitches()) as $switchKey) {
            $switchValue = SettingsService::getSettingValue($switchKey);
            if ($switchValue !== null) {
                $values[$switchKey] = $switchValue;
            }
        }

        $cards = [];
        foreach (\App\Support\FeatureRegistrations::settingSwitches() as $key => $meta) {
            $settingEnabled = isset($values[$key]) ? $values[$key] == 1 : $meta['default'];

            $linkedSlug = \App\Support\FeatureRegistrations::linkedFeatures()[$key] ?? null;
            $feature = $linkedSlug ? $features->pull($linkedSlug) : null;

            $cards[] = [
                'toggle'    => 'setting',
                'key'       => $key,
                'label'     => $meta['label'],
                'icon'      => $meta['icon'],
                'slug'      => $feature ? $key . ' + ' . $feature->slug : $key,
                'image_url' => self::resolveImageUrl(($feature->image ?? null) ?: $meta['image']),
                'feature'   => $feature,
                'enabled'   => $feature ? ($settingEnabled && $feature->status) : $settingEnabled,
            ];
        }

        foreach (\App\Support\FeatureRegistrations::aggregates() as $group => $meta) {
            $members = collect($meta['slugs'])
                ->map(fn ($slug) => $features->pull($slug))
                ->filter();

            if ($members->isEmpty()) {
                continue;
            }

            // Enabled only when EVERY member row is on (AND) — a diverged
            // group shows disabled and one toggle-on converges it.
            $cards[] = [
                'toggle'    => 'aggregate',
                'key'       => $group,
                'label'     => $meta['label'],
                'icon'      => $meta['icon'],
                'slug'      => $members->pluck('slug')->implode(' + '),
                'image_url' => self::resolveImageUrl(($members->firstWhere('image', '!=', null)->image ?? null) ?: $meta['image']),
                'feature'   => null,
                'enabled'   => $members->every(fn ($feature) => (bool) $feature->status),
            ];
        }

        $services = $this->servicesBySwitch();
        $names = $this->namesBySwitch();
        $notes = \App\Support\FeatureRegistrations::cardNotes();
        foreach ($features as $feature) {
            $cards[] = [
                'note'      => isset($notes[$feature->slug]) ? $notes[$feature->slug]($feature) : null,
                'services'  => $services[$feature->slug] ?? [],
                'toggle'    => 'feature',
                'key'       => $feature->id,
                'label'     => null,
                'name'      => $names[$feature->slug] ?? null,
                'icon'      => null,
                'slug'      => $feature->slug,
                'image_url' => self::resolveImageUrl($feature->image ?: (\App\Support\FeatureRegistrations::cardImages()[$feature->slug] ?? null)),
                'feature'   => $feature,
                'enabled'   => (bool) $feature->status,
            ];
        }

        $installed = $this->installedFeatures();
        $marketCard = $this->marketCard();

        return parent::index($content
            ->title(trans('AppFeature'))
            ->body(view('admin.app_features_cards', compact('cards', 'installed', 'marketCard'))));
    }

    /**
     * The outside services each installed feature lists in feature.json (requires_services), by the feature's app switch: a card of this page is an
     * app_features row, and that row's slug is the switch.
     *
     * @return array<string,list<array{key:string,label:string,url:string,available:bool}>>
     */
    private function servicesBySwitch(?\App\Features\FeatureRegistry $registry = null): array
    {
        $out = [];
        foreach (($registry ?? \App\Features\FeatureRegistry::make())->all() as $slug => $manifest) {
            $services = \App\Support\ExternalServices::forManifest($manifest);
            if ($services !== []) {
                $out[(string) ($manifest['app_switch'] ?? $slug)] = $services;
            }
        }

        return $out;
    }

    /**
     * The card title of each installed feature, by its app switch: the feature's own name (feature.json name.key, its lang files, in the
     * reader's language). The app_features row keeps whatever an old install wrote there (the slug, "Targets Feature") and is not rewritten;
     * a feature whose key its files do not answer is left out, and its card falls back to the row.
     *
     * @return array<string,string>
     */
    private function namesBySwitch(?\App\Features\FeatureRegistry $registry = null): array
    {
        $out = [];
        foreach (($registry ?? \App\Features\FeatureRegistry::make())->all() as $slug => $manifest) {
            $key = $manifest['name']['key'] ?? null;
            if (is_string($key) && ($text = trans($key)) !== $key && is_string($text) && $text !== '') {
                $out[(string) ($manifest['app_switch'] ?? $slug)] = $text;
            }
        }

        return $out;
    }

    /**
     * Every feature and add-on installed on this server, with its state: the app's own list of what it can do. An add-on follows its feature.
     *
     * @return list<array{slug:string,kind:string,parent:?string,name:string,version:string,open:?bool}> `open` is the app switch (null: no switch)
     */
    private function installedFeatures(): array
    {
        $manifests = \App\Features\FeatureRegistry::make()->all();
        $switches = AppFeature::query()->pluck('status', 'slug');

        $rows = [];
        foreach ($manifests as $slug => $m) {
            $name = \App\Features\FeatureRegistry::displayName($m, $slug);
            $switch = $m['app_switch'] ?? null;
            $rows[] = [
                'slug' => $slug,
                'kind' => (string) ($m['kind'] ?? 'feature'),
                'parent' => $m['parent'] ?? null,
                'name' => $name,
                'version' => (string) ($m['version'] ?? ''),
                'open' => $switch !== null && $switches->has($switch) ? (bool) $switches[$switch] : null,
            ];
        }

        // features first (by name), each followed by its add-ons
        usort($rows, fn ($a, $b) => [$a['parent'] ?? $a['slug'], $a['parent'] !== null, $a['name']] <=> [$b['parent'] ?? $b['slug'], $b['parent'] !== null, $b['name']]);

        return $rows;
    }

    /** The fixed card of this screen: the App Go Market, where new features and add-ons come from. */
    private function marketCard(): array
    {
        // images[theme][size] => URL of the art (lg desktop, md tablet, sm phone); the dark one is the same file for every customer
        $images = [];
        foreach (['light', 'dark'] as $theme) {
            foreach (['lg', 'md', 'sm'] as $size) {
                $path = config('appgo.market_card_image_prefix') . "-{$theme}-{$size}.svg";
                if (is_file(public_path($path))) {
                    $images[$theme][$size] = asset($path);
                }
            }
        }

        return [
            'url' => (string) config('appgo.market_url'),
            'title' => __('appgo_market_card_title'),
            'text' => __('appgo_market_card_text'),
            'cta' => __('appgo_market_card_cta'),
            'images' => $images,
        ];
    }

    /**
     * Legacy cards URL — the cards are the index now, keep old bookmarks alive.
     */
    public function preview()
    {
        return redirect(admin_url('app-features'));
    }

    /**
     * AJAX: flip an app_features row status. Cache app_feature_status_{slug}
     * is flushed by the AppFeature model saved() hook — without that flush the
     * switch would be a no-op (AppFeatureService caches rememberForever).
     */
    public function toggleFeatureStatus(Request $request)
    {
        if (!Admin::user()->can('*')) {
            Permission::check('edit-' . $this->permission_name);
        }

        $data = $request->validate([
            'id'     => 'required|integer|exists:app_features,id',
            'status' => 'required|boolean',
        ]);

        $feature = AppFeature::findOrFail($data['id']);
        $feature->status = $data['status'] ? 1 : 0;
        $feature->save();

        return response()->json(['status' => true, 'message' => __('Settings updated successfully!')]);
    }

    /**
     * AJAX: flip every app_features row of an AGGREGATE_FEATURES group in one
     * request (the group renders as one card). Each row is saved through the
     * model so its saved() hook flushes app_feature_status_{slug} — a bulk
     * update would leave the middleware serving stale rememberForever values.
     */
    public function toggleAggregate(Request $request)
    {
        if (!Admin::user()->can('*')) {
            Permission::check('edit-' . $this->permission_name);
        }

        $data = $request->validate([
            'group'  => 'required|string|in:' . implode(',', array_keys(\App\Support\FeatureRegistrations::aggregates())),
            'status' => 'required|boolean',
        ]);

        $status = $data['status'] ? 1 : 0;

        foreach (AppFeature::whereIn('slug', \App\Support\FeatureRegistrations::aggregates()[$data['group']]['slugs'])->get() as $feature) {
            if ($feature->status != $status) {
                $feature->status = $status;
                $feature->save();
            }
        }

        return response()->json(['status' => true, 'message' => __('Settings updated successfully!')]);
    }

    /**
     * AJAX: flip one of the settings-table switches the app reads. Persists
     * through the Setting model so SettingObserver::saved flushes all_settings
     * (the cache VersionController::getSettingsArray serves the app from) plus
     * the per-key caches; the per-key put mirrors SettingsController::update.
     *
     * Keys in LINKED_FEATURES render as one merged card, so the same request
     * also flips the paired app_features row (through the model — its saved()
     * hook flushes app_feature_status_{slug}, otherwise the API gate would
     * keep serving the stale rememberForever value).
     */
    public function toggleSetting(Request $request)
    {
        if (!Admin::user()->can('*')) {
            Permission::check('edit-settings');
        }

        $data = $request->validate([
            'key'   => 'required|string|in:' . implode(',', array_keys(\App\Support\FeatureRegistrations::settingSwitches())),
            'value' => 'required|boolean',
        ]);

        // Linked keys also flip an app_features row (the API gate), so they
        // need edit-app-feature on top of edit-settings — otherwise an
        // edit-settings-only admin could escalate through this endpoint.
        // Checked before any write: the request fails whole with 403 rather
        // than silently flipping one layer only.
        $linkedSlug = \App\Support\FeatureRegistrations::linkedFeatures()[$data['key']] ?? null;
        if ($linkedSlug && !Admin::user()->can('*')) {
            Permission::check('edit-' . $this->permission_name);
        }

        $value = $data['value'] ? '1' : '0';

        (new SettingsService())->set($data['key'], $value);

        // the same hooks as saving the generic settings page (a feature closing its own switch does its clean-up there, e.g. the cinema)
        \App\Support\SettingsGuard::runOnSave([$data['key'] => $value]);

        if ($linkedSlug) {
            $feature = AppFeature::where('slug', $linkedSlug)->first();
            if ($feature && $feature->status != $data['value']) {
                $feature->status = $data['value'] ? 1 : 0;
                $feature->save();
            }
        }

        return response()->json(['status' => true, 'message' => __('Settings updated successfully!')]);
    }

}

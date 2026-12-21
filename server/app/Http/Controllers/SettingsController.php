<?php

namespace App\Http\Controllers;

use App\helper\TimeHelper;
use Log;
use Cache;
use App\Models\User;
use App\Models\Config;
use App\Helpers\Common;
use App\Services\SettingsService;
use App\Models\BrandImage;
use Illuminate\Support\Str;
use Illuminate\Http\Request;
use Encore\Admin\Facades\Admin;
use App\Models\Language;
use Encore\Admin\Auth\Permission;
use Illuminate\Support\Facades\File;

class SettingsController extends Controller
{
    public $permission_name = 'settings';

    /** Upload (or replace) the login screen's background video. mp4 only, 10 MB. */
    public function storeLoginVideo(Request $request)
    {
        if (!Admin::user()->can('*')) {
            Permission::check('edit-' . $this->permission_name);
        }

        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
            'login_background_video' => [
                'required', 'file',
                'mimetypes:' . implode(',', \App\Support\LoginBackgroundVideo::MIMES),
                'max:' . (\App\Support\LoginBackgroundVideo::MAX_MB * 1024),
            ],
        ]);
        if ($validator->fails()) {
            admin_toastr($validator->errors()->first(), 'error');

            return back();
        }

        \App\Support\LoginBackgroundVideo::replace($request->file('login_background_video'));
        admin_toastr(__('Settings updated successfully!'), 'success');

        return back();
    }

    /** Remove the login background video; the app goes back to its own background. */
    public function destroyLoginVideo()
    {
        if (!Admin::user()->can('*')) {
            Permission::check('edit-' . $this->permission_name);
        }

        \App\Support\LoginBackgroundVideo::remove();
        admin_toastr(__('Settings updated successfully!'), 'success');

        return back();
    }

    /** The app's loading icon: type (default / Lottie JSON / GIF / WebP / PNG that spins), the file (up to 300 KB, checked by content) and an optional tint. */
    public function storeLoader(Request $request)
    {
        if (!Admin::user()->can('*')) {
            Permission::check('edit-' . $this->permission_name);
        }

        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
            'loader_type' => ['required', 'string', \Illuminate\Validation\Rule::in(\App\Support\BrandLoader::TYPES)],
            'loader_file' => ['nullable', 'file', 'max:' . \App\Support\BrandLoader::MAX_KB],
            'loader_tint' => ['nullable', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/D'],
            'loader_spin' => ['nullable', 'numeric', 'between:0.5,3'],
        ], [
            'loader_type.*' => 'Choose a loading icon type',
            'loader_file.*' => 'The loading icon is larger than 300 KB',
            'loader_tint.*' => 'The tint must be a colour like #1A2B3C',
            'loader_spin.*' => 'The spin time must be between 0.5 and 3 seconds',
        ]);
        if ($validator->fails()) {
            admin_toastr(__($validator->errors()->first()), 'error');

            return back();
        }

        try {
            \App\Support\BrandLoader::save($request->input('loader_type'), $request->file('loader_file'), $request->input('loader_tint'), $request->filled('loader_spin') ? (float) $request->input('loader_spin') : null);
        } catch (\App\Support\BrandLoaderRefused $e) {
            admin_toastr(__($e->getMessage()), 'error');

            return back();
        }
        admin_toastr(__('Settings updated successfully!'), 'success');

        return back();
    }

    public function update(Request $request)
    {
        if (!Admin::user()->can('*')) {
            Permission::check('edit-' . $this->permission_name);
        }

        $data = $request->except(['_token', 'current_tab', 'inner_tab_type']);

        // Brand: the one application-name field is the default language's copy (one field, saved as the default language's text)
        if (array_key_exists('app_title', $data)) {
            $data[\App\Support\I18n\DefaultLanguageText::key('app_title')] = $data['app_title'];
            unset($data['app_title']);
        }

        // Brand > Contact information: an e-mail and two numbers, each optional; one that is posted must be what it says
        $data = \App\Support\ContactInfo::normalize($data);
        if (($contactRefusal = \App\Support\ContactInfo::refusal($data)) !== null) {
            admin_toastr($contactRefusal, 'error');

            return back()->withInput();
        }

        // This loop persists whatever keys the request names, gated by one
        // slug. A protected key is not one of them: each has a guarded, audited
        // writer of its own, and the Setting model refuses it here anyway - so
        // this is the difference between a message and a half-saved page.
        $data = \App\Support\SettingsGuard::canonicalKeys($data);
        $data = \App\Services\SettingsService::withoutProtectedSettingKeys($data, $refused);

        if ($refused !== []) {
            admin_toastr(__('protected_settings_not_saved_here', ['keys' => implode(', ', $refused)]), 'error');
        }

        // An untouched secret box posts nothing; a value a feature's rule
        // refuses is refused before anything on the page is written.
        $data = \App\Support\SettingsGuard::normalize($data);

        if (($refusal = \App\Support\SettingsGuard::refusal($data)) !== null) {
            admin_toastr($refusal, 'error');

            return back();
        }

        // A feature's switch is turned on only when everything its rule asks for is stored (or
        // arrives in this same save). Checked before ANY write (uploads included), so a refusal saves nothing.
        $this->refuseActivationWithoutSecrets($data);

        // Panel/app background + brand background inputs were removed with the
        // Theme settings tab (colors are fixed in code now). Strip any stray
        // posts of those legacy fields so they are never persisted; the route
        // itself stays tolerant of them (no 500 on an old cached form).
        unset(
            $data['background_type'], $data['background_color'],
            $data['gradient_1'], $data['gradient_2'], $data['gradient_3'],
            $data['brand_background_type'], $data['brand_background_image'],
            $data['brand_image'], $data['box_background_color'], $data['dark_mode']
        );

        unset($data['app_background_image'], $data['brand_background_image_reset']);

        // every file field of the page is stored here, so what a feature does with its own picture (a settings save hook) sees its path
        foreach ($data as $key => $value) {
            if ($value instanceof \Illuminate\Http\UploadedFile) {
                $data[$key] = Common::upload('images', $value);
            }
        }

        // Process and save settings.
        // The app-sync timestamp (colors_updated_at) is
        // bumped centrally in SettingObserver::saved, for a save of one of the six
        // colours or of a bottom-bar icon only, on
        // the Setting::updateOrCreate calls below — as a proper Unix timestamp,
        // the format VersionController::isUpdated compares against. The old
        // per-key settings()->set($cacheKey, true) wrote a BOOLEAN (true), which
        // the app-check coerced to 1 and never saw as newer, so the mobile never
        // refetched colors. It also polluted settings.json with a *_updated_at
        // boolean for every non-color key. Removed.

        // A setting is one plain value; an array (x[]=1) cannot be stored, so it is refused before anything is written.
        $notPlain = array_keys(array_filter($data, fn ($value) => ! is_null($value) && ! is_scalar($value) && ! $value instanceof \Illuminate\Http\UploadedFile));
        if ($notPlain !== []) {
            admin_toastr(__('setting_value_must_be_plain', ['keys' => implode(', ', $notPlain)]), 'error');

            return back();
        }

        // after the plain-value check: a refused page must not have flipped a gateway switch
        \App\Support\SettingsGuard::runOnSave($data);

        foreach ($data as $key => $value) {

            if ($value instanceof \Illuminate\Http\UploadedFile) {
                $value = Common::upload('images', $value);
            }

            // Single write per key, guarded so a null value never overwrites an
            // existing setting with NULL. SettingsService::set() persists via
            // Setting::updateOrCreate(), which fires SettingObserver::saved()
            // — the sole place cache invalidation for `settings` writes lives
            // (a product decision). favicon/app_title are in the observer's
            // unconditional forget list, so they no longer need a manual
            // Cache::forget() here either.
            if (!is_null($value)) {
                (new SettingsService())->set($key, $value);
            }
        }


        // All_settings, settings.app_title_ar/en and the theme/color
        // keys are already forgotten unconditionally by SettingObserver::
        // refreshCache() on every Setting save above (in the foreach loop) —
        // this block duplicated that list by hand, and out of step with it
        // (missing the brand-color/grad siblings the observer's list carries,
        // present in this one). all_configs is a different table/store
        // (Common::getConf, not written by this method) and stays.
        Cache::forget('all_configs');

        $redirectUrl = url(config('admin.route.prefix') . '/settings');

        if ($request->has('current_tab')) {
            $redirectUrl .= '?tab=' . $request->current_tab;
            if ($request->has('inner_tab_type')) {
                $redirectUrl .= '&type=' . $request->inner_tab_type;
            }
             if ($request->has('inner_tab_type_hash')) {
                $redirectUrl .= '#' . $request->inner_tab_type_hash;
            }
            admin_toastr(__('Settings updated successfully!'), 'success');
            return redirect($redirectUrl);
        }

        admin_toastr(__('Settings updated successfully!'), 'success');
        return redirect()->back();
    }


    /**
     * @param  array<string, mixed>  $data  the posted settings (after the protected-key filter)
     */
    private function refuseActivationWithoutSecrets(array $data): void
    {
        $data = \App\Support\SettingsGuard::normalize($data);

        foreach (\App\Support\SettingsGuard::activationRefusals($data) as $refusal) {
            if ($refusal['toast']) {
                admin_toastr($refusal['message'], 'error');
            }

            throw \Illuminate\Validation\ValidationException::withMessages([$refusal['field'] => $refusal['message']]);
        }
    }

    public function updateAppConfig(Request $request)
    {
        if (!Admin::user()->can('*')) {
            Permission::check('edit-' . $this->permission_name);
        }
        $data = \App\Support\ContactInfo::normalize($request->except(['_token', 'current_tab', 'inner_tab_type']));
        if (($contactRefusal = \App\Support\ContactInfo::refusal($data)) !== null) {
            admin_toastr($contactRefusal, 'error');

            return back();
        }

        // Same generic-writer rule as update() above - see
        // Common::withoutProtectedSettingKeys.
        $data = \App\Support\SettingsGuard::canonicalKeys($data);
        $data = \App\Services\SettingsService::withoutProtectedSettingKeys($data, $refused);

        if ($refused !== []) {
            admin_toastr(__('protected_settings_not_saved_here', ['keys' => implode(', ', $refused)]), 'error');
        }

        // A feature switch posted here is held to the same check.
        $this->refuseActivationWithoutSecrets($data);

        // The app's colours are Settings > App colors, and the page, the top band and the bottom bar take no background of their own
        // (no colour, ramp or picture): a post that still carries those fields (an old page open in a tab) is not stored.
        foreach (array_keys($data) as $key) {
            if (in_array($key, ['app_palette', 'brand_primary', 'brand_card', 'brand_ink', 'brand_border', 'brand_background', 'brand_header_bg', 'brand_nav_bg'], true)
                || Str::startsWith($key, ['region_', 'remove_region_', 'brand_region_'])) {
                unset($data[$key]);
            }
        }

        // The retired ways of choosing a look (the stored look and the old new-theme flag, owner 2026-11-19) are not stored by any post: a theme is
        // chosen in Themes. Written in pieces on purpose: the themes feature keeps the old names out of the code.
        foreach (['app_ui_' . 'variant', 'is_new_' . 'theme_enabled'] as $retired) {
            unset($data[$retired]);
        }

        // The bottom bar's icons are App icons (Settings > App icons, App\Support\AppIcons): this page does not read or store them.
        // The colours version is not written here. SettingObserver moves it (PanelColors::publish) when a row the colours answer is built from is
        // saved below (a bottom-bar icon), and for no other key: this page used to write a colour time on every save of it, so a changed support
        // number made every phone fetch the colours again.
        // Process and save settings
        foreach ($data as $key => $value) {

            if ($value instanceof \Illuminate\Http\UploadedFile) {
                $value = Common::upload('images', $value);
            }

            // Never persist an empty color: an empty hex breaks color parsing in
            // the app and blanks the whole UI to white. Skip the key so the
            // existing (or brand-default) value is preserved.
            if (Str::contains($key, 'color') && is_string($value) && trim($value) === '') {
                continue;
            }

            if (!is_null($value)) {
                (new SettingsService())->set($key, $value);
            }
        }

        // All_settings is already forgotten unconditionally by
        // SettingObserver::refreshCache() on every Setting save in the loop
        // above — this duplicated it.

        admin_toastr(__('Settings updated successfully!'), 'success');

        $redirectUrl = url(config('admin.route.prefix') . '/settings');

        if ($request->has('current_tab')) {
            $redirectUrl .= '?tab=' . $request->current_tab;
            if ($request->has('inner_tab_type')) {
                $redirectUrl .= '&type=' . $request->inner_tab_type;
            }
        }

        return redirect($redirectUrl);
    }
}

<?php

namespace Modules\Gifts\Http\Controllers\Web;

use App\Admin\Controllers\MainController;
use App\Models\Setting;
use App\Services\Media\MediaTypeDetector;
use App\Services\Media\MediaTypeResolver;
use App\Services\Media\MediaUploader;
use App\Services\SettingsService;
use Illuminate\Http\Request;
use Modules\Gifts\Support\GiftBannerLook;
use Encore\Admin\Auth\Permission;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Layout\Content;
use Modules\Gifts\Support\GiftSettingsSections;

/**
 * Gift Settings: one page in the Gifts menu section for every gift-related tunable that used to be scattered (the normal combo delay,
 * the stop switch, the platform's gift cut). The lucky gifts' combo and economy are on the Lucky Gift Settings page of the add-on. It was SettingController::giftSettings in the base; the permission it checks
 * is the one it always checked (browse-settings).
 *
 * Every field keeps its original save route/key/table: this only gathers what the sections show. An add-on of the gifts may still draw
 * a section here (GiftSettingsSections); the lucky gifts do not any more.
 */
class GiftSettingsController extends MainController
{
    public $permission_name = 'settings';

    public function giftSettings(Content $content)
    {
        if (! Admin::user()->can('*')) {
            Permission::check('browse-' . $this->permission_name);
        }

        // Combo durations (Setting table), cached.
        $settings = (new SettingsService())->all();

        return parent::index($content
            ->header(__('Gift Settings'))
            ->body(view('gifts::admin.gift_settings', [
                'settings' => $settings,
                // the kill switch for every gift send (setting close_open_gifts): shown to platform admins only, as its route demands
                'killSwitch' => Admin::user()->can('*') ? (int) settings()->get('close_open_gifts') : null,
                'addOnSections' => GiftSettingsSections::render(),
                // the gift banner section: the threshold (blank = the reader's 2000) and the default strip (blank = the one the app carries)
                'bannerThresholdValue' => SettingsService::getSettingValue('total_gift_price'),
                'bannerDefaultImage' => SettingsService::getSettingValue(GiftBannerLook::DEFAULT_IMAGE_KEY),
                'bannerDefaultType' => (SettingsService::getSettingValue(GiftBannerLook::DEFAULT_TYPE_KEY) ?? 'image'),
            ])));
    }

    /**
     * Saves the "Gift banner" section: the coin value a gift must reach to draw a strip (the key the announcing place reads, `total_gift_price`) and the
     * default strip. A blank threshold removes the row (the reader's default applies); "back to the app's strip" removes the default.
     */
    public function saveBanner(Request $request)
    {
        if (! Admin::user()->can('*')) {
            Permission::check('edit-' . $this->permission_name);
        }

        $data = $request->validate([
            'total_gift_price' => ['nullable', 'integer', 'min:0', 'max:' . GiftBannerRangeController::CEILING],
            'gift_banner_default' => ['nullable', 'file', 'max:' . (MediaUploader::MAX_SIZE_MB * 1024)],
            'gift_banner_default_type' => ['nullable', 'string', 'in:' . GiftBannerRangeController::TYPE],
            'gift_banner_default_reset' => ['nullable', 'boolean'],
        ]);

        if (trim((string) ($data['total_gift_price'] ?? '')) === '') {
            Setting::where('key', 'total_gift_price')->get()->each->delete();
        } else {
            (new SettingsService())->set('total_gift_price', (string) $data['total_gift_price']);
        }

        if (! empty($data['gift_banner_default_reset'])) {
            foreach ([GiftBannerLook::DEFAULT_IMAGE_KEY, GiftBannerLook::DEFAULT_TYPE_KEY] as $key) {
                Setting::where('key', $key)->get()->each->delete();
            }
        } elseif ($request->hasFile('gift_banner_default')) {
            // the app draws an SVGA strip only: another file is refused before it is stored
            if (MediaTypeDetector::detect($request->file('gift_banner_default')) !== GiftBannerRangeController::TYPE) {
                admin_error(__('Only an SVGA banner can be drawn for now.'));

                return redirect(admin_url('gift-settings'));
            }
            $uploaded = MediaUploader::upload($request->file('gift_banner_default'));
            $type = MediaTypeResolver::resolve(
                detected: $uploaded['detected_type'] ?? null,
                posted: $data['gift_banner_default_type'] ?? null,
                previous: SettingsService::getSettingValue(GiftBannerLook::DEFAULT_TYPE_KEY),
                manualOverride: MediaTypeResolver::manualFlag('gift_banner_default_type'),
            );
            (new SettingsService())->set(GiftBannerLook::DEFAULT_IMAGE_KEY, (string) $uploaded['path']);
            (new SettingsService())->set(GiftBannerLook::DEFAULT_TYPE_KEY, $type ?: 'image');
        } elseif (! empty($data['gift_banner_default_type']) && SettingsService::getSettingValue(GiftBannerLook::DEFAULT_IMAGE_KEY)) {
            (new SettingsService())->set(GiftBannerLook::DEFAULT_TYPE_KEY, $data['gift_banner_default_type']);
        }

        admin_toastr(__('Saved successfully'), 'success');

        return redirect(admin_url('gift-settings'));
    }
}

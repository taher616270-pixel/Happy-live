<?php

namespace App\Http\Controllers;

use App\Support\FeatureCalls;
use App\Support\PanelColors;
use Encore\Admin\Facades\Admin;
use Illuminate\Http\Request;

/**
 * Settings > App colors: the six colours the admin owns; the app's other colours (and the whole dark look) are computed from them. Saving and "back to default" need
 * the settings edit permission (or the '*' one); the values are judged by PanelColors, and a submission with one bad colour stores nothing.
 *
 * A named theme (any but the default) has colours of its own that the panel does not change: while the theme in use says so (the feature call
 * themes.fixed_colors_active, true), saving and "back to default" are refused with the theme's own line, and the page shows it with the fields off. With no
 * answer (the feature is off or not installed, or the call says nothing) the page works as it always did.
 */
class PanelColorsController extends Controller
{
    private function authorizeEdit(): void
    {
        $admin = Admin::user();
        abort_unless($admin && ($admin->can('*') || $admin->can('edit-settings')), 403);
    }

    /** the line to show while a named theme owns the colours, or null when the admin may change them */
    public static function lockedMessage(): ?string
    {
        if (FeatureCalls::call('themes.fixed_colors_active', false) !== true) {
            return null;
        }
        $key = 'themes::colors.locked';

        return \Illuminate\Support\Facades\Lang::has($key) ? __($key) : __('Colours are not available on this theme. To change the colours, switch to the default theme first');
    }

    private function refuseWhileLocked(): void
    {
        if (($message = self::lockedMessage()) !== null) {
            admin_toastr($message, 'error');

            throw \Illuminate\Validation\ValidationException::withMessages(['colors' => $message]);
        }
    }

    public function update(Request $request)
    {
        $this->authorizeEdit();
        $this->refuseWhileLocked();

        $errors = PanelColors::save((array) $request->input('colors', []));
        if ($errors !== []) {
            $message = __('These colors are not valid, nothing was saved: :fields', ['fields' => implode(', ', array_keys($errors))]);
            admin_toastr($message, 'error');

            // 422 for a script, back to the form with the typed values for the page
            throw \Illuminate\Validation\ValidationException::withMessages(['colors' => $message]);
        }

        admin_toastr(__('Colors saved'), 'success');

        return back();
    }

    public function reset(Request $request)
    {
        $this->authorizeEdit();
        $this->refuseWhileLocked();

        PanelColors::reset();
        admin_toastr(__('Colors went back to default'), 'success');

        return back();
    }
}

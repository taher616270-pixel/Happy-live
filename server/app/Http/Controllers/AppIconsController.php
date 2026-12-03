<?php

namespace App\Http\Controllers;

use App\Support\AppIconFile;
use App\Support\AppIcons;
use Encore\Admin\Facades\Admin;
use Illuminate\Http\Request;

/**
 * Settings > App icons: the icons of the app the admin may replace (App\Support\AppIcons). Saving and "use the default" need the settings edit permission
 * (or the '*' one). A key that no icon of a feature that is on carries is refused, so a request cannot write a row of its own naming; each file is
 * judged by AppIconFile and the ones that pass are kept even when another of the same form did not.
 *
 * An icon declared hidden_in_base belongs to the feature that draws it on its own page, under that feature's permission: this controller (the settings permission)
 * neither stores nor resets it, whatever the request names.
 */
class AppIconsController extends Controller
{
    private function authorizeEdit(): void
    {
        $admin = Admin::user();
        abort_unless($admin && ($admin->can('*') || $admin->can('edit-settings')), 403);
    }

    public function update(Request $request)
    {
        $this->authorizeEdit();
        $files = $request->file('icons');
        $files = is_array($files) ? array_filter($files, fn ($f) => $f instanceof \Illuminate\Http\UploadedFile && $f->isValid()) : [];

        $saved = 0;
        $refused = [];
        foreach ($files as $key => $file) {
            if (self::ownedByAFeaturePage((string) $key)) {
                $refused[] = e(AppIcons::entry((string) $key)['label'] ?? (string) $key) . ': ' . __('This icon is set from the page of its feature');

                continue;
            }
            try {
                AppIcons::store((string) $key, $file);
                $saved++;
            } catch (\InvalidArgumentException $e) {
                $refused[] = e(AppIcons::entry((string) $key)['label'] ?? (string) $key) . ': ' . self::reason($e->getMessage(), AppIcons::entry((string) $key));
            }
        }
        if ($files === []) {
            admin_toastr(__('Choose a picture for at least one icon'), 'error');
        } elseif ($saved > 0) {
            admin_toastr(__('Icons saved'), 'success');
        }
        if ($refused !== []) {
            admin_toastr(__('These pictures were not saved:') . ' ' . implode('; ', $refused), 'error');
        }

        return back();
    }

    public function reset(Request $request)
    {
        $this->authorizeEdit();
        abort_if(self::ownedByAFeaturePage((string) $request->input('key')), 403);
        try {
            AppIcons::reset((string) $request->input('key'));
            admin_toastr(__('The icon went back to the picture bundled in the app'), 'success');
        } catch (\InvalidArgumentException) {
            abort(404);
        }

        return back();
    }

    /** a declared icon the feature that owns it uploads from its own page (hidden_in_base) */
    private static function ownedByAFeaturePage(string $key): bool
    {
        return (AppIcons::entry($key)['hidden_in_base'] ?? false) === true;
    }

    /** the panel's own line for a refusal code of AppIconFile */
    private static function reason(string $code, ?array $entry = null): string
    {
        $ratio = is_array($entry['ratio'] ?? null) ? $entry['ratio'] : null;

        return match ($code) {
            'ratio' => __('The ratio is wrong: :ratio is required', ['ratio' => ($ratio[0] ?? '?') . ':' . ($ratio[1] ?? '?')]),
            'size' => $ratio !== null
                ? __('The picture must be from :min to :max pixels wide', ['min' => $entry['min_width'] ?? AppIconFile::MIN_SIDE, 'max' => $entry['max_width'] ?? AppIconFile::MAX_SIDE])
                : __('The picture must be a square, from 96 to 512 pixels'),
            'too_large' => __('The file is larger than the limit'),
            'format' => __('This file type is not supported'),
            'animated' => __('An animated picture is not allowed'),
            'svg_unsafe' => __('The svg holds something that is not allowed'),
            default => __('The file could not be read'),
        };
    }
}

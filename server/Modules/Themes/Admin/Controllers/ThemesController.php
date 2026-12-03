<?php

declare(strict_types=1);

namespace Modules\Themes\Admin\Controllers;

use App\Admin\Controllers\MainController;
use App\Services\SettingsService;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Layout\Content;
use App\Features\FeatureRegistry;
use App\Support\FeatureSwitch;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Modules\Themes\Entities\Theme;
use Modules\Themes\Services\DeclaredLooks;
use Modules\Themes\Services\ThemeTemplates;
use Modules\Themes\Services\ThemeBook;

/**
 * Themes: a name and a look per page. The admin builds a theme (or makes one from a ready-made template), picks the look of each page
 * the features declared (grouped by feature, with the preview), and turns one on. Gate: themes.manage (checked here; the action names
 * avoid index/show/update on purpose, like the other pages of this kind).
 */
class ThemesController extends MainController
{
    public const MANAGE = 'themes.manage';

    public function page(Content $content)
    {
        $this->authorizeManager();

        $declared = DeclaredLooks::all();
        $themes = Theme::query()->with('looks')->orderBy('id')->get();
        $active = (int) (SettingsService::getSettingValue(ThemeBook::ACTIVE_KEY) ?? 0);

        $rows = $themes->map(function (Theme $theme) use ($declared): array {
            $picked = $theme->looks->pluck('look_id', 'point')->all();

            return [
                'theme' => $theme,
                'picked' => $picked,
                'orphans' => ThemeBook::orphans($theme),
                'mix' => ThemeBook::mixWarnings(array_intersect_key($picked, $declared)),
                'images' => ThemeBook::imagesOf($theme),
            ];
        });

        $templates = array_map(function (array $t) use ($declared): array {
            $t['usable'] = count(array_intersect_key($t['looks'], $declared));
            $t['skipped'] = count($t['looks']) - $t['usable'];
            $t['palette'] = ThemeTemplates::palette($t['key']);

            return $t;
        }, ThemeTemplates::all());

        // the form offers what an admin may choose: a client's package (palette, profile page, bar) comes only with its template
        $groups = collect(DeclaredLooks::offered())->groupBy(fn (array $d): string => $d['feature'], preserveKeys: true);
        $manifests = FeatureSwitch::manifests();
        $titles = $groups->keys()->mapWithKeys(fn (string $f): array => [$f => $f === 'base' ? __('The app itself') : FeatureRegistry::displayName($manifests[$f] ?? [], $f)])->all();

        return $content->title(__('Themes'))->body(view('themes::admin.themes', [
            'rows' => $rows,
            'active' => $active,
            'declared' => $declared,
            'groups' => $groups,
            'titles' => $titles,
            'templates' => $templates,
        ])->render());
    }

    public function save(Request $request)
    {
        $this->authorizeManager();
        $data = $request->validate(['id' => ['nullable', 'integer'], 'name' => ['required', 'string', 'max:120'], 'looks' => ['nullable', 'array']]);
        // a point left on "default" is not stored: the page draws its own default
        $looks = array_filter((array) ($data['looks'] ?? []), static fn ($look): bool => is_string($look) && $look !== '');

        ThemeBook::save(! empty($data['id']) ? (int) $data['id'] : null, (string) $data['name'], $looks);
        admin_toastr(__('Saved Successfully'), 'success');

        return redirect(admin_url('themes'));
    }

    public function fromTemplate(Request $request)
    {
        $this->authorizeManager();
        $key = (string) $request->validate(['template' => ['required', 'string', 'max:60']])['template'];
        $template = collect(ThemeTemplates::all())->firstWhere('key', $key);
        abort_if($template === null, 404);

        // the template names pages; a page no feature that is on declares is left out (that page draws its default)
        $declared = DeclaredLooks::all();
        $looks = array_filter($template['looks'], static fn (string $look, string $point): bool => isset($declared[$point]['looks'][$look]), ARRAY_FILTER_USE_BOTH);
        ThemeBook::save(null, $template['name'], $looks, fromTemplate: true);
        admin_toastr(__('Saved Successfully'), 'success');

        return redirect(admin_url('themes'));
    }

    public function activate(int $id)
    {
        $this->authorizeManager();
        ThemeBook::activate($id);
        admin_toastr(__('Saved Successfully'), 'success');

        return redirect(admin_url('themes'));
    }

    public function deactivate()
    {
        $this->authorizeManager();
        ThemeBook::deactivate();
        admin_toastr(__('Saved Successfully'), 'success');

        return redirect(admin_url('themes'));
    }

    public function delete(int $id)
    {
        $this->authorizeManager();
        try {
            ThemeBook::delete($id);
        } catch (ValidationException $e) {
            admin_toastr((string) collect($e->errors())->flatten()->first(), 'error');

            return redirect(admin_url('themes'));
        }
        admin_toastr(__('Deletion done'), 'success');

        return redirect(admin_url('themes'));
    }

    /** The one header file of the theme (the panel offers one field: "Header file"). */
    public function image(Request $request, int $id)
    {
        $this->authorizeManager();
        Theme::query()->findOrFail($id);
        $file = $request->file('header_file');
        if ($file === null) {
            return redirect(admin_url('themes'));
        }
        try {
            ThemeBook::setImage($id, 'header_image', 'all', $file);
        } catch (ValidationException $e) {
            admin_toastr((string) collect($e->errors())->flatten()->first(), 'error');

            return redirect(admin_url('themes'));
        }
        admin_toastr(__('Saved Successfully'), 'success');

        return redirect(admin_url('themes'));
    }

    public function removeImage(Request $request, int $id)
    {
        $this->authorizeManager();
        Theme::query()->findOrFail($id);
        ThemeBook::removeHeaderFile($id);
        admin_toastr(__('Deletion done'), 'success');

        return redirect(admin_url('themes'));
    }

    /** The one bottom bar file of the theme (the panel's field "Bottom bar file"): the same kinds and checks as the header file. */
    public function navbarImage(Request $request, int $id)
    {
        $this->authorizeManager();
        Theme::query()->findOrFail($id);
        $file = $request->file('navbar_file');
        if ($file === null) {
            return redirect(admin_url('themes'));
        }
        try {
            ThemeBook::setImage($id, 'navbar_image', 'all', $file);
        } catch (ValidationException $e) {
            admin_toastr((string) collect($e->errors())->flatten()->first(), 'error');

            return redirect(admin_url('themes'));
        }
        admin_toastr(__('Saved Successfully'), 'success');

        return redirect(admin_url('themes'));
    }

    public function removeNavbar(Request $request, int $id)
    {
        $this->authorizeManager();
        Theme::query()->findOrFail($id);
        ThemeBook::removeNavbarFile($id);
        admin_toastr(__('Deletion done'), 'success');

        return redirect(admin_url('themes'));
    }

    private function authorizeManager(): void
    {
        $admin = Admin::user();
        abort_unless($admin !== null && ($admin->can(self::MANAGE) || $admin->can('*')), 403);
    }
}

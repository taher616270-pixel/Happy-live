<?php

namespace App\Admin\Controllers;

use App\Models\Language;
use App\Support\I18n\LanguageDeletionRefused;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Form;
use Encore\Admin\Grid;
use Encore\Admin\Layout\Content;
use Illuminate\Http\Request;

/**
 * Language management.
 *
 * This screen is the whole "add a language" workflow: create the row here, drop
 * the matching resources/lang/<code>.json in, done. Nothing else in the codebase
 * carries a language list any more — enabledCodes()/defaultCode() read this table.
 */
class LanguageController extends MainController
{
    protected $title = 'Language';

    public $permission_name = 'language';

    public function index(Content $content)
    {
        return parent::index($content
            ->title(__('Languages'))
            ->description(__('Add a language, choose its text direction, and pick the default'))
            ->body($this->grid()));
    }

    public function create(Content $content)
    {
        return parent::create($content->title(__('Languages'))->body($this->form()));
    }

    public function edit($id, Content $content)
    {
        return parent::edit($id, $content->title(__('Languages'))->body($this->form()->edit($id)));
    }

    protected function grid()
    {
        $grid = new Grid(new Language());
        \App\Admin\Support\GridSearch::over($grid, ['native_name', 'code']);

        $grid->model()->orderByDesc('is_default')->orderBy('id');

        $cell = fn (string $kind, Language $language, array $more = []) => view('admin.languages.cell', ['kind' => $kind, 'language' => $language] + $more)->render();

        // the table fits the screen - the name in its own language, the English one and the code are one cell
        $grid->column('native_name', __('Name'))->display(function () use ($cell) {
            return $cell('name', $this);
        });

        $grid->column('direction', __('Direction'))->display(function () use ($cell) {
            return $cell('direction', $this);
        });

        $canEdit = Admin::user()->can('edit-' . $this->permission_name) || Admin::user()->can('*');

        $grid->column('is_enabled', __('Is enabled'))->display(function () use ($cell, $canEdit) {
            return $cell('enabled', $this, ['canEdit' => $canEdit]);
        });

        // the completion figures of every language (translation_stats): the default switch reads how many texts a language still lacks
        $stats = \Illuminate\Support\Facades\DB::table('translation_stats')->get()->groupBy('language_code');

        $grid->column('is_default', __('default language'))->display(function () use ($cell, $stats) {
            $missing = $this->is_default ? 0 : ($this->code === \App\Support\I18n\TranslationText::SOURCE_LANGUAGE ? 0 : (int) ($stats[$this->code] ?? collect())->sum(fn ($row) => max(0, $row->total - $row->translated)));

            return $cell('default', $this, ['missing' => $missing]);
        });

        // the three completion figures (app / panel / content) in one cell, a kit progress bar each
        $grid->column('completion', __('translations_screen.complete'))->display(function () use ($stats, $cell) {
            $parts = [];
            foreach ([[1, __('translations_screen.app')], [2, __('translations_screen.panel')], [3, __('translations_screen.content')]] as [$scopeId, $scopeLabel]) {
                $row = ($stats[$this->code] ?? collect())->firstWhere('scope', $scopeId);
                $parts[] = ['label' => (string) $scopeLabel, 'percent' => ($row && $row->total > 0) ? (int) round(100 * $row->translated / $row->total) : null];
            }

            return $cell('completion', $this, ['parts' => $parts]);
        });

        if (Admin::user()->can('browse-translations') || Admin::user()->isAdministrator()) {
            $grid->column('translate_language', ' ')->display(function () use ($cell) {
                return $cell('translate', $this);
            });
        }

        if (Admin::user()->can('languages-delete-translations') || Admin::user()->can('*')) {
            $grid->column('delete_language', ' ')->display(function () use ($cell) {
                return $cell('delete', $this);
            });
            $grid->footer(function () {
                return view('admin.translations.deleted-languages', ['deleted' => Language::onlyTrashed()->orderByDesc('deleted_at')->get(['id', 'code', 'name', 'deleted_at'])]);
            });
        }

        $grid->disableRowSelector();
        $grid->disableExport();

        if (!$canEdit) {
            $grid->disableCreateButton();
            $grid->disableActions();
        } else {
            $grid->actions(function (Grid\Displayers\Actions $actions) {
                $actions->disableView();

                // Deleting a language would orphan every translated row that
                // points at its code; disabling is the reversible operation.
                $actions->disableDelete();
            });
        }

        return $grid;
    }

    protected function form()
    {
        $form = new Form(new Language());
        $this->disableFormTools($form);

        $form->text('code', __('Code'))
            ->rules(['required', 'max:8', 'regex:' . Language::CODE_PATTERN, 'unique:languages,code,{{id}}'])
            ->help(__('ISO code the app sends in X-localization, e.g. en, ar, es. It must match the translation file name.'));

        $form->text('native_name', __('Name in its own language'))
            ->rules(['nullable', 'max:100'])
            ->help(__('Shown in the in-app language picker, e.g. العربية, English.'));

        $form->text('name', __('Name'))->rules(['required', 'max:100']);

        $form->select('direction', __('Direction'))
            ->options([
                'LTR' => __('Left to Right (LTR)'),
                'RTL' => __('Right to Left (RTL)'),
            ])
            ->default('LTR')
            ->rules(['required', 'in:LTR,RTL'])
            ->help(__('Drives text direction everywhere; set RTL for Arabic, Persian and Hebrew.'));

        // a new language starts disabled and not default: the switch and the "set default" button in the table do both, with their checks
        $form->saving(function (Form $form) {
            if (! $form->model()->getKey()) {
                $form->input('is_enabled', 0);
                $form->input('is_default', 0);
            }
        });

        return $form;
    }

    /**
     * MainController guards index/create/edit/update/destroy but inherits
     * store() straight from HasResourceActions, so the POST needs its own check.
     */
    public function store()
    {
        \Encore\Admin\Auth\Permission::check('create-' . $this->permission_name);

        return parent::store();
    }

    /** the gate of the delete and restore actions: its own named permission, or the platform administrator (a 403, never a hidden button) */
    private function allow(string $slug): void
    {
        abort_unless(Admin::user()->can($slug) || Admin::user()->isAdministrator(), 403);
    }

    /** A language has no detail page: its address (a form action, a bookmark) opens the edit form instead of a 405. */
    public function showLanguage($id)
    {
        return redirect(admin_url('languages/' . (int) $id . '/edit'));
    }

    /** Soft delete, restorable. The default language and the last enabled one refuse. */
    public function destroyLanguage($id)
    {
        $this->allow('languages-delete-translations');

        $language = Language::findOrFail($id);
        try {
            $language->delete();
            admin_toastr(__('translations_screen.deleted'), 'success');
        } catch (LanguageDeletionRefused $e) {
            admin_toastr(__($e->reason === LanguageDeletionRefused::IS_DEFAULT ? 'translations_screen.cannot_delete_default' : 'translations_screen.cannot_delete_last'), 'error');
        }

        return redirect(admin_url('languages'));
    }

    public function restoreLanguage($id)
    {
        $this->allow('languages-delete-translations');

        Language::onlyTrashed()->findOrFail($id)->restore();
        admin_toastr(__('translations_screen.saved'), 'success');

        return redirect(admin_url('languages'));
    }

    /**
     * The switch of the table: turns a language on or off at once. The default and the last enabled language stay on, and a language
     * with no translated text at all (nothing to show its users but the default) cannot be turned on.
     */
    public function toggleEnabled(Request $request, $id)
    {
        \Encore\Admin\Auth\Permission::check('edit-' . $this->permission_name);

        $language = Language::findOrFail($id);
        $enable = $request->boolean('enabled');

        if ($enable === (bool) $language->is_enabled) {
            return redirect(admin_url('languages'));
        }

        if (! $enable && ($language->is_default || ! Language::query()->where('id', '!=', $language->id)->where('is_enabled', true)->exists())) {
            admin_toastr(__('translations_screen.cannot_disable'), 'error');

            return redirect(admin_url('languages'));
        }

        if ($enable && $language->code !== \App\Support\I18n\TranslationText::SOURCE_LANGUAGE
            && ! \Illuminate\Support\Facades\DB::table('translation_stats')->where('language_code', $language->code)->where('translated', '>', 0)->exists()) {
            admin_toastr(__('translations_screen.cannot_enable'), 'error');

            return redirect(admin_url('languages'));
        }

        $language->is_enabled = $enable;
        $language->save();
        admin_toastr(__('Settings updated successfully!'), 'success');

        return redirect(admin_url('languages'));
    }

    /**
     * One-click default switch from the grid. Goes through the model so the
     * saving() hook demotes the previous default and the registry cache is busted.
     */
    public function makeDefault($id)
    {
        \Encore\Admin\Auth\Permission::check('edit-' . $this->permission_name);

        $language = Language::findOrFail($id);
        $language->is_enabled = true;
        $language->is_default = true;
        try {
            $language->save();
        } catch (\App\Support\I18n\LanguageDefaultRefused $e) {
            admin_toastr(__('translations_screen.cannot_default', ['missing' => $e->missing]), 'error');

            return redirect(admin_url('languages'));
        }

        admin_toastr(__('Settings updated successfully!'), 'success');

        return redirect(admin_url('languages'));
    }
}

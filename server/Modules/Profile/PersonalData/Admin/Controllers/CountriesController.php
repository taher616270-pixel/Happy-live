<?php

namespace Modules\Profile\PersonalData\Admin\Controllers;

use App\Admin\Controllers\MainController;
use App\Helpers\Common;
use App\Support\I18n\DefaultLanguageText;
use Encore\Admin\Auth\Permission;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Form;
use Encore\Admin\Grid;
use Encore\Admin\Layout\Content;
use Illuminate\Support\Facades\Blade;
use Modules\Profile\PersonalData\Admin\Actions\DeleteCountryAction;
use Modules\Profile\PersonalData\Entities\Country;
use Modules\Profile\PersonalData\Services\CountryRemoval;

/**
 * The Countries page: every country with its flag, names, ISO code, dial code, users and status; add, edit (the flag may be uploaded, else the
 * bundled file of the ISO code is used) and delete (DeleteCountryAction: the people get no country, anything else that uses the country refuses).
 */
class CountriesController extends MainController
{
    public $permission_name = 'country';

    public function index(Content $content)
    {
        return parent::index($content->title(__('country_admin.title'))->body($this->grid()));
    }

    public function create(Content $content)
    {
        return parent::create($content->title(__('country_admin.title'))->body($this->form()));
    }

    public function edit($id, Content $content)
    {
        return parent::edit($id, $content->title(__('country_admin.title'))->body($this->form()->edit($id)));
    }

    public function store()
    {
        Permission::check('create-' . $this->permission_name);

        return $this->form()->store();
    }

    protected function grid()
    {
        $grid = new Grid(new Country);
        $grid->model()->withCount('users')->orderByDesc('status')->orderBy('e_name');

        $grid->filter(function (Grid\Filter $filter) {
            $filter->disableIdFilter();
            $filter->expand();
            $filter->where(function ($query) {
                $like = '%' . addcslashes(trim((string) $this->input), '%_\\') . '%';
                $query->where(fn ($q) => $q->where('name', 'like', $like)->orWhere('e_name', 'like', $like)->orWhereRaw('CAST(translations AS CHAR) like ?', [$like])->orWhere('iso', 'like', $like)->orWhere('iso3', 'like', $like));
            }, __('country_admin.search'), 'search');
        });

        $grid->id(__('ID'));
        // ONE name, in the reader's language (the catalogue's chain: the reader's language, the default language, English, the old columns)
        $grid->column('name', __('country_admin.name'))->display(function ($value) {
            return Blade::render(
                '<span class="pnl-ucell"><x-panel.avatar :src="$flag" :name="$label" size="xs" /><bdi class="pnl-ucell__name">{{ $label }}</bdi></span>',
                ['flag' => $this->flag ? getImagePath($this->flag) : null, 'label' => $this->transName()]
            );
        });
        $grid->column('iso', __('country_admin.iso'));
        $grid->column('phone_code', __('country_admin.phone'));
        $grid->column('users_count', __('country_admin.users'))->display(fn ($n) => (int) $n);
        if (Admin::user()->can('status-switch-' . $this->permission_name) || Admin::user()->can('*')) {
            $grid->column('status', __('country_admin.status'))->switch(Common::getSwitchStates());
        }
        $this->extendGrid($grid);   // who may not add, edit or delete sees no add button, no edit link and no row selector
        $grid->disableExport();
        $grid->actions(function ($actions) {
            $actions->disableView();
            $actions->disableDelete();   // the base delete runs a plain DELETE; the action below is the delete of this page
            $actions->add(new DeleteCountryAction());
        });

        return $grid;
    }

    /** whether another country already carries this name (the default language's, or the old Arabic / English copy), in any letter case */
    public static function nameTaken(string $name, ?int $exceptId): bool
    {
        $lower = mb_strtolower(trim($name));

        return Country::query()
            ->where(fn ($q) => $q->whereRaw('LOWER(e_name) = ?', [$lower])->orWhereRaw('LOWER(name) = ?', [$lower])
                ->orWhereRaw('LOWER(JSON_UNQUOTE(JSON_EXTRACT(translations, ?))) = ?', ['$."' . \App\Models\Language::defaultCode() . '"', $lower]))
            ->when($exceptId, fn ($q) => $q->where('id', '!=', $exceptId))
            ->exists();
    }

    protected function form()
    {
        $form = new Form(new Country);

        $form->display('id', __('ID'));
        // ONE name box, the default language's; the other languages are corrected on the translations page
        $form->text('name', __('country_admin.name'))
            ->customFormat(fn ($stored) => ($id = (int) request()->route('country')) && ($row = Country::query()->find($id)) ? $row->defaultName() : $stored)
            ->help(__('country_admin.name_hint'))
            ->creationRules(DefaultLanguageText::rules(DefaultLanguageText::code(), ['string', 'max:191', fn ($attr, $value, $fail) => self::nameTaken((string) $value, null) ? $fail(__('country_admin.exists')) : null]))
            ->updateRules(DefaultLanguageText::rules(DefaultLanguageText::code(), ['string', 'max:191', fn ($attr, $value, $fail) => self::nameTaken((string) $value, (int) request()->route('country')) ? $fail(__('country_admin.exists')) : null]));
        $form->text('iso', __('country_admin.iso'))
            ->creationRules(['required', 'string', 'size:2', 'unique:countries,iso'])
            ->updateRules(['required', 'string', 'size:2', 'unique:countries,iso,{{id}}']);
        $form->text('iso3', __('country_admin.iso3'))
            ->creationRules(['nullable', 'string', 'max:3', 'unique:countries,iso3'])
            ->updateRules(['nullable', 'string', 'max:3', 'unique:countries,iso3,{{id}}']);
        // not unique on purpose: +1 is shared by about twenty countries
        $form->text('phone_code', __('country_admin.phone'))->rules(['required', 'string', 'max:10']);
        $form->countryFlag('flag', __('country_admin.flag'))->rules('nullable|image|mimes:jpg,jpeg,png,webp|max:512')->help(__('country_admin.flag_hint'));
        $form->switch('status', __('country_admin.status'))->states(Common::getSwitchStates())->default(1);

        $form->saving(function (Form $form) {
            // the box is the default language's name: the model puts it into `translations` (and keeps the old columns in step), it is not the Arabic column
            $form->model()->defaultNameInput = trim((string) $form->name);
            $form->name = (string) ($form->model()->getOriginal('name') ?? $form->name);
            if ($form->iso) {
                $form->iso = strtoupper($form->iso);
            }
            if ($form->iso3) {
                $form->iso3 = strtoupper($form->iso3);
            }
        });
        $form->saved(function (Form $form) {
            $country = $form->model();
            // no picture uploaded: the bundled flag of the ISO code (none when the code has no file)
            if (trim((string) $country->flag) === '' && $country->iso) {
                $file = 'images/flags/' . strtolower($country->iso) . '.svg';
                if (is_file(public_path($file))) {
                    $country->forceFill(['flag' => $file])->saveQuietly();
                    Country::flushListCaches();
                }
            }
            CountryRemoval::forget((string) $country->iso);
        });

        return $form;
    }
}

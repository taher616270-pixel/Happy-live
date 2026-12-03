<?php

declare(strict_types=1);

namespace Modules\WordFilter\Http\Controllers\Admin;

use App\Admin\Controllers\MainController;
use App\Admin\Grid\KitEmpty;
use App\Helpers\Common;
use App\Models\Language;
use Encore\Admin\Auth\Permission;
use Encore\Admin\Form;
use Encore\Admin\Grid;
use Encore\Admin\Layout\Content;
use Encore\Admin\Show;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Modules\WordFilter\Entities\SensitiveWord;

/**
 * The one screen of the word filter (`admin/sensitive-words`): a tab per language (owner 11-21), each the list of that language only.
 * The admin adds words to a list by hand (one per line), and deletes or switches off a word; one list never touches another. The
 * permission names are the ones the panel already holds (browse/create/edit/delete/show-sensitive-word).
 */
class SensitiveWordController extends MainController
{
    public $permission_name = 'sensitive-word';

    public function index(Content $content)
    {
        return parent::index($content
            ->title(__('Word Filter'))
            ->body($this->grid()));
    }

    public function show($id, Content $content)
    {
        return parent::show($id, $content
            ->title(__('Word Filter'))
            ->body($this->detail($id)));
    }

    public function edit($id, Content $content)
    {
        return parent::edit($id, $content
            ->title(__('Word Filter'))
            ->body($this->form()->edit($id)));
    }

    public function create(Content $content)
    {
        return parent::create($content
            ->title(__('Word Filter'))
            ->body($this->form()));
    }

    /** the add form: the words typed one per line go into the list of the chosen language */
    public function store()
    {
        Permission::check('create-' . $this->permission_name);

        $data = request()->validate([
            'lang' => ['required', 'string', Rule::in(array_keys($this->languages()))],
            'terms' => ['required', 'string', 'max:100000'],
        ]);
        $added = SensitiveWord::addTerms($data['lang'], preg_split('/\R/u', $data['terms']) ?: []);
        admin_toastr(trans_choice('word_filter::admin.added', $added, ['count' => $added]));

        return $this->toList($data['lang']);
    }

    protected function grid(): Grid
    {
        $languages = $this->languages();
        $lang = $this->currentLanguage($languages);

        $grid = new Grid(new SensitiveWord());
        $grid->model()->where('lang', $lang)->orderByDesc('id');
        $grid->disableCreateButton();
        \App\Admin\Support\GridSearch::over($grid, ['term']);

        $counts = DB::table('sensitive_words')->whereNotNull('lang')->groupBy('lang')->pluck(DB::raw('COUNT(*)'), 'lang')->all();
        $grid->header(fn () => view('word_filter::admin.language_tabs', [
            'languages' => $languages,
            'current' => $lang,
            'counts' => $counts,
        ])->render());

        $addUrl = admin_url('sensitive-words/create') . '?lang=' . urlencode($lang);
        KitEmpty::set($grid, __('word_filter::admin.empty_title'), __('word_filter::admin.empty_text'), $addUrl, __('word_filter::admin.add_words'), ['lang']);

        $grid->column('term', __('Word'))->display(fn ($term) => view('word_filter::admin.masked_term', ['term' => (string) $term])->render());
        $grid->column('replacement', __('Replacement'));
        $grid->column('is_active', __('Is active'))->switch(Common::getSwitchStates());
        $grid->column('created_at', __('Created at'));

        return $grid;
    }

    protected function detail($id): Show
    {
        $show = new Show(SensitiveWord::findOrFail($id));

        $show->field('lang', __('word_filter::admin.language'));
        $show->field('term', __('Word'));
        $show->field('replacement', __('Replacement'));
        $show->field('is_active', __('Is active'));
        $show->field('created_at', __('Created at'));
        $show->field('updated_at', __('Updated at'));

        return $show;
    }

    protected function form(): Form
    {
        $form = new Form(new SensitiveWord());
        $languages = $this->languages();

        if ($this->isAdding()) {
            $form->setAction(admin_url('sensitive-words'));
            $form->select('lang', __('word_filter::admin.language'))->options($languages)
                ->default($this->currentLanguage($languages))->required();
            $form->textarea('terms', __('word_filter::admin.words'))->rows(12)
                ->help(__('word_filter::admin.one_per_line'))->required();

            return $form;
        }

        $id = (int) collect(request()->route()?->parameters() ?? [])->first();
        $lang = (string) SensitiveWord::query()->whereKey($id)->value('lang');
        $form->display('lang', __('word_filter::admin.language'))->with(fn ($code) => $languages[$code] ?? $code);
        $form->text('term', __('Word'))->rules([
            'required', 'string', 'max:' . SensitiveWord::MAX_LENGTH,
            Rule::unique('sensitive_words', 'term')->where('lang', $lang)->ignore($id),
        ]);
        $form->text('replacement', __('Replacement'))->default('***');
        $form->switch('is_active', __('Is active'))->states(Common::getSwitchStates())->default(1);
        $form->saving(function (Form $form) {
            if (is_string($form->term)) {
                $form->term = trim($form->term);
            }
        });
        $form->saved(fn (Form $form) => $this->toList((string) $form->model()->lang));

        return $form;
    }

    /**
     * The tabs: every language the panel has switched on, then any other language a list exists for (a list is never hidden), by name.
     *
     * @return array<string,string> code => name
     */
    private function languages(): array
    {
        $out = Language::query()->where('is_enabled', true)->orderBy('sort_order')->pluck('name', 'code')->all();
        foreach (DB::table('sensitive_words')->whereNotNull('lang')->distinct()->orderBy('lang')->pluck('lang') as $code) {
            $out[$code] ??= strtoupper((string) $code);
        }
        foreach ($out as $code => $name) {
            $out[$code] = self::nameIn((string) $code, (string) $name);
        }

        return $out;
    }

    /** the language's name in the panel's own language (Arabic panel: العربية، الإنجليزية); the stored value stays the code. The panel's name when intl does not know the code */
    public static function nameIn(string $code, string $fallback): string
    {
        $name = class_exists(\Locale::class) ? \Locale::getDisplayLanguage($code, app()->getLocale()) : '';

        return $name !== '' && strcasecmp($name, $code) !== 0 ? mb_convert_case($name, MB_CASE_TITLE, 'UTF-8') : $fallback;
    }

    /** @param array<string,string> $languages */
    private function currentLanguage(array $languages): string
    {
        $asked = request()->query('lang');
        if (is_string($asked) && isset($languages[$asked])) {
            return $asked;
        }
        $panel = app()->getLocale();
        if (isset($languages[$panel])) {
            return $panel;
        }
        $default = Language::query()->where('is_enabled', true)->where('is_default', true)->value('code');

        return is_string($default) && isset($languages[$default]) ? $default : (string) (array_key_first($languages) ?? 'en');
    }

    /** a word shown to the admin: the first and last letter and stars between, so a list of insults does not open on the screen */
    public static function mask(string $term): string
    {
        $chars = mb_str_split($term);
        $n = count($chars);
        if ($n <= 2) {
            return str_repeat('*', $n);
        }
        $middle = array_map(fn ($c) => trim($c) === '' ? $c : '*', array_slice($chars, 1, $n - 2));

        return $chars[0] . implode('', $middle) . $chars[$n - 1];
    }

    private function isAdding(): bool
    {
        return in_array(request()->route()?->getActionMethod(), ['create', 'store'], true);
    }

    private function toList(string $lang): RedirectResponse
    {
        return redirect(admin_url('sensitive-words') . '?lang=' . urlencode($lang));
    }
}

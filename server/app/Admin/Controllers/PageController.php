<?php

namespace App\Admin\Controllers;


use Encore\Admin\Auth\Permission;
use Encore\Admin\Facades\Admin;
use App\Models\Page;
use Encore\Admin\Form;
use Encore\Admin\Grid;
use Encore\Admin\Show;
use Encore\Admin\Layout\Content;
use App\Admin\Controllers\MainController;
use Encore\Admin\Controllers\HasResourceActions;

class PageController extends MainController
{

    /**
     * The base keeps the five fixed pages only (their text is edited here, nothing else): creating and deleting pages is the
     * pages feature's, which does it through App\Contracts\PageCatalog on the same table.
     */
    public function store()
    {
        abort(404);
    }

    public function destroy($id)
    {
        $page = Page::query()->findOrFail($id);
        abort_if($page->is_system || app(\App\Contracts\PageCatalog::class)->isSystem((string) $page->name), 403, __('A fixed page cannot be renamed or deleted.'));

        return parent::destroy($id);
    }
    use HasResourceActions;
    public $permission_name = 'page';

    /**
     * The Pages screen: one screen under Settings (admin/pages), a tab strip with the system pages and the tabs features register
     * (PanelSlots 'pages.tab'), the text of a fixed page edited in place. See resources/views/admin/pages/index.blade.php.
     */
    public function index(Content $content)
    {
        $catalog = app(\App\Contracts\PageCatalog::class);

        return parent::index($content
            ->title(trans('Pages'))
            ->body(view('admin.pages.index', [
                'pages' => Page::query()->whereIn('name', $catalog->systemNames())->orderBy('id')->get()->unique('name')->keyBy('name'),
                'catalog' => $catalog,
                'canEdit' => Admin::user()->can('*') || Admin::user()->can('edit-' . $this->permission_name),
            ])));
    }

    /** one editor, on the list screen */
    public function show($id, Content $content)
    {
        Permission::check('show-' . $this->permission_name);

        return redirect(admin_url('pages?name=' . Page::query()->findOrFail($id)->name) . '#editor');
    }

    public function edit($id, Content $content)
    {
        Permission::check('edit-' . $this->permission_name);

        return redirect(admin_url('pages?name=' . Page::query()->findOrFail($id)->name) . '#editor');
    }

    public function create(Content $content)
    {
        abort(404);
    }

    /**
     * What a fixed page's editor saves: the text in the default language (HTML or plain text). The name stays.
     */
    protected function form()
    {
        $form = new Form(new Page);
        $this->disableFormTools($form);
        $form->textarea('content', __('Page content'))->rules(\App\Support\I18n\DefaultLanguageText::rules(\App\Support\I18n\DefaultLanguageText::code(), ['string']));
        $form->saving(function (Form $form) {
            $page = $form->model();
            abort_unless($page && $page->exists, 404);
            // the name of a page is not something this form writes, whatever the request carries
            $form->name = $page->name;
            // ONE text is typed: the default language's; it goes to that language's column and the other copy stays as it is
            $column = \App\Support\LegalDocuments::defaultColumn();
            if ($column !== 'content') {
                // content_en is no field of this form, so it is set on the model that is saved (the sanitising save hook cleans it like any other write)
                $page->content_en = (string) $form->content;
                $form->content = $page->getOriginal('content');
            }
        });
        $form->saved(function () {
            admin_toastr(trans('admin.save_succeeded'), 'success');

            return redirect(admin_url('pages'));
        });

        return $form;
    }
}

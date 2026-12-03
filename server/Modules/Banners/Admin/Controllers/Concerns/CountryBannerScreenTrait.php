<?php

namespace Modules\Banners\Admin\Controllers\Concerns;

use Modules\Banners\Contracts\BannerMarketplace;
use App\Helpers\Common;
use App\Support\BannerEventTargets;
use Encore\Admin\Form;
use Encore\Admin\Grid;
use Encore\Admin\Show;

/**
 * The country banner screen - the list and the form of the banners a country manager shows to the users of its own country. They
 * cost nothing: no coin is taken from the country wallet and nothing is asked of an admin (owner 2026-11-05). The hooks:
 *
 *   bannerCountryId()               the country whose banners this screen shows
 *   narrowBannerGrid()              extra grid narrowing (the portal's ?itemNotification=)
 *   bannerIdSortable()              whether the id column sorts
 */
trait CountryBannerScreenTrait
{
    /**
     * The banners feature, through its port. A server without it has no banners to list or book: every entry of this screen answers 404
     * as if the screen did not exist (the menu link may still be there).
     */
    protected function banners(): BannerMarketplace
    {
        $port = app(BannerMarketplace::class);

        abort_unless($port->available(), 404);

        return $port;
    }

    abstract protected function bannerCountryId(): ?int;

    /**
     * The country of this screen, or the screen is closed: an account with no country (a manager that is gone, and so its assistant) has
     * no banners and makes none. Every entry asks here before it reads or writes, so a banner is never given country 0, the one
     * "country" all the accounts without a country would share.
     */
    protected function ownCountryOrAbort(): int
    {
        $countryId = $this->bannerCountryId();

        abort_if($countryId === null || $countryId < 1, 404, __('Banner not found'));

        return $countryId;
    }


    /**
     * The resource actions, here rather than from HasResourceActions so that the two
     * that name a banner check the banner first: a banner outside this screen's
     * country is a 404 for update and destroy exactly as for show and edit. Without
     * it a country account could rewrite or delete another country's banner by id.
     */
    public function update($id)
    {
        $this->authorizeHomeCarouselForPortal($id, true);

        return $this->form()->update($id);
    }

    public function store()
    {
        return $this->form()->store();
    }

    public function destroy($id)
    {
        $this->authorizeHomeCarouselForPortal($id, true);

        return $this->form()->destroy($id);
    }


    protected function narrowBannerGrid(Grid $grid): void
    {
    }

    protected function bannerIdSortable(): bool
    {
        return false;
    }

    /**
     * Make a grid builder.
     *
     * @return Grid
     */
    protected function grid()
    {
        $grid = new Grid($this->banners()->bannerModel());
        $countryId = $this->ownCountryOrAbort();
        $this->narrowBannerGrid($grid);

        $this->banners()->scopeToCountry($grid->model(), $countryId);

        $idColumn = $grid->id(__('ID'));
        if ($this->bannerIdSortable()) {
            $idColumn->sortable();
        }
        $grid->column('img', __('Image'))->image('', 235, 77);

        $grid->disableExport();
        $grid->disableActions();

        return $grid;
    }

    /**
     * Make a show builder.
     *
     * @param mixed $id
     * @return Show
     */
    protected function detail($id)
    {
        $this->authorizeHomeCarouselForPortal($id);

        $show = new Show($this->banners()->bannerModel()->newQuery()->findOrFail($id));



        return $show;
    }

    /**
     * Make a form builder.
     *
     * @return Form
     */

    /**
     * A country manager may only see a banner that is displayed to their
     * own country - the same scope grid() already applies via
     * whereHas('countries', ...). 404 rather than 403 so the existence of
     * another tenancy's banner is not disclosed. Same shape as the other scoped portal screens.
     */
    protected function authorizeHomeCarouselForPortal($id, bool $forChange = false): void
    {
        $countryId = $this->ownCountryOrAbort();

        // Form::update() and Form::destroy() both explode('a,b') the id, so the
        // check must see every id they will touch: where('id', '5,9') matches
        // banner 5 alone (MySQL casts the string), which let a country send
        // '<own>,<foreign>' and delete the foreign banner.
        $ids = array_map('trim', explode(',', (string) $id));

        foreach ($ids as $one) {
            if (!ctype_digit($one) || (int) $one < 1) {
                abort(404, __('Banner not found'));
            }
        }

        $ids = array_values(array_unique(array_map('intval', $ids)));

        $scope = $this->banners()->countryScope($countryId, $ids);

        if ($scope['found'] !== count($ids)) {
            abort(404, __('Banner not found'));
        }

        // A banner displayed to other countries as well is theirs too: one
        // country must not rewrite or delete what another is showing.
        if ($forChange) {
            if ($scope['shared']) {
                abort(403, __('This banner is shared with another country and cannot be changed here.'));
            }
        }
    }


    protected function form()
    {
        $this->ownCountryOrAbort();

        $form = new Form($this->banners()->bannerModel());

        $this->disableFormTools($form);

        $this->addBasicFields($form);
        $this->addTimeSettings($form);
        $this->addContentType($form);
        $this->addCountryDisplay($form);

        $this->syncCountryDisplayBeforeSave($form);
        $this->syncCountryRelationsAfterSave($form);

        // Form::destroy removes the image files BEFORE it deletes the row: ask the banners port first, for every id of the request
        $form->deleting(function (Form $form, $ids) {
            $why = $this->banners()->deletionRefusal((string) $ids);

            return $why === null ? null : response()->json(['status' => false, 'message' => $why], 422);
        });

        return $form;
    }


    protected function addBasicFields(Form $form)
    {
        $form->display(__('ID'));
        $form->number('sort', __('Sort'))->default(1);
        $form->image('img', __('Image'))->required();
        $form->switch('enable', __('Enable'))->states(Common::getSwitchStates())->default(true);
    }


    protected function addTimeSettings(Form $form)
    {
        $form->select('form', __('Time View Type'))->options([
            0 => __(''),
            1 => __('Hours'),
            2 => __('Days'),
            3 => __('Months')
        ])->when('in', [1, 2, 3], fn(Form $form) => $form->number('input', __('Input'))->min(1)->rules(['nullable', 'integer', $this->banners()->durationRule()])); // ONE field for the three units (#703)
    }


    protected function addContentType(Form $form)
    {
        // the kinds of event a banner can open are announced by the features that own those pages (the same list the admin form offers)
        $kinds = array_map(fn (string $label): string => __($label), BannerEventTargets::labelKeys(BannerEventTargets::CAROUSEL));
        $types = ['normal' => __('Normal'), 'link' => __('URL')];
        if ($kinds !== []) {
            $types['event'] = __('Events');
        }

        $type = $form->select('type', __('Type'))->options($types);

        $type->when('link', function (Form $form) {
            $form->url('url', __('URL'))->rules('required|url');
        });

        if ($kinds !== []) {
            $type->when('event', function (Form $form) use ($kinds) {
                $form->select('event_type', __('Events'))->options($kinds);
            });
        }
    }

    protected function addCountryDisplay(Form $form)
    {
        $form->hidden('display_at')->default(json_encode(['country']));

        //  $form->belongsToMany('countries', Countries::class, __('Country'))->required();
    }


    protected function syncCountryDisplayBeforeSave(Form $form)
    {
        $form->saving(function (Form $form) {
            $form->model()->display_at = json_encode(['country']);
            $form->display_at = json_encode(['country']);
        });
    }


    protected function syncCountryRelationsAfterSave(Form $form)
    {
        $countryId = $this->ownCountryOrAbort();

        $form->saved(function (Form $form) use ($countryId) {
            $model = $form->model();

            $formInput = request('input') ?? $model->input ?? 0;
            $formForm  = request('form') ?? $model->form ?? 1;

            $this->banners()->showInCountry($model, $countryId, (int) $formInput, (int) $formForm);
        });
    }
}

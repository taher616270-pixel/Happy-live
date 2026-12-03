<?php

namespace Modules\Banners\Admin\Controllers;

use Modules\Banners\Admin\Controllers\Concerns\CountryBannerScreenTrait;
use App\Admin\Controllers\MainController;
use Encore\Admin\Grid;
use Encore\Admin\Layout\Content;

/**
 * The country portal's banner screen: the banners a country manager shows to the users of its own country, free of charge. The screen
 * itself is CountryBannerScreenTrait; what is the portal's own is below: the country is the signed-in account's.
 */
class CountryHomeCarouselController extends MainController
{
    use CountryBannerScreenTrait;

    public $permission_name = 'banner';

    public function index(Content $content)
    {
        return parent::index($content
            ->header(trans('Banner'))
            ->row(function ($row) {
                $row->column(12, $this->grid());
            }));
    }

    /**
     * Show interface.
     *
     * @param mixed $id
     * @param Content $content
     * @return Content
     */
    public function show($id, Content $content)
    {
        return parent::show($id, $content
            ->title(trans('HomeCarousel'))
            ->body($this->detail($id)));
    }

    /**
     * Edit interface.
     *
     * @param mixed $id
     * @param Content $content
     * @return Content
     */
    public function edit($id, Content $content)
    {
        $this->authorizeHomeCarouselForPortal($id);

        return parent::edit($id, $content
            ->title(trans('HomeCarousel'))
            ->body($this->form()->edit($id)));
    }

    public function create(Content $content)
    {
        return parent::create($content
            ->title(trans('HomeCarousel'))
            ->body($this->form()));
    }

    /**
     * The country the signed-in account works in, from the scope port: an assistant works in its manager's country (its own column is
     * what it was made with), and an account with no country (a manager that is gone) has none. Nothing of the request is read.
     */
    protected function bannerCountryId(): ?int
    {
        $areas = app(\App\Contracts\AdminRecordScope::class)->accountScope((int) auth()->id())['area_ids'] ?? [];

        return array_values(array_filter(array_map('intval', $areas), fn (int $id) => $id > 0))[0] ?? null;
    }

    /** The bell's "view" link opens the list on the one banner it is about. */
    protected function narrowBannerGrid(Grid $grid): void
    {
        $grid->model()->when(request('itemNotification'), function ($query, $itemNotification) {
            $query->where('id', $itemNotification);
        });
    }
}

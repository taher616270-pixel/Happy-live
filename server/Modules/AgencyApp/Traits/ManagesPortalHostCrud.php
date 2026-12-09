<?php

namespace Modules\AgencyApp\Traits;

use Encore\Admin\Layout\Content;
use Encore\Admin\Show;
use App\Models\User;

/**
 * The CRUD wrapper shared by Modules\AgencyApp\Http\Controllers\Admin\Screens\Portal\RegionPortalAgencyUserController
 * and Modules\AgencyApp\Http\Controllers\Admin\Screens\Portal\CountryPortalAgencyUserController - the
 * "manage my agency's hosts" screen each portal exposes at /users.
 *
 * authorizeUser() lives on the one class that uses this trait,
 * Modules\AgencyApp\Http\Controllers\Admin\Screens\PortalAgencyUsersController (#447 wave C): it
 * asks PortalScope for the 'user' scope - own country for a country account,
 * the area's countries for a region, nothing for an account that reaches no
 * country - and show()/edit()/update() below call through
 * $this->authorizeUser($id): the account-takeover guard that screen documents.
 *
 * What the two portals still do differently is data on that class (the
 * portalKey of each alias: read-only or not, four URLs) and the way a host's
 * country is set (a country stamps its own, a region picks one of its own).
 *
 * Verified byte-identical between both portals before extraction (see
 * tools/extract_agencyuser_trait.php run log in the 2026-09-02 dedup pass).
 *
 * Owner decision 2026-09-29 (#344): a region manager only writes its OWN
 * accounts now - the hosts it manages through this screen are view-only for
 * region. hostPortalIsReadOnly() (false by default) is the minimal additive
 * hook, same shape as BdPortalTrait::bdPortalIsReadOnly().
 */
trait ManagesPortalHostCrud
{
    // $title and $permission_name are declared on the class using this
    // trait, not here: MainController (Region's/Country's parent) and
    // Encore's own AdminController already declare these properties with
    // their own defaults, and a trait redeclaring one with a different
    // default is a fatal "incompatible property" error at class-load time -
    // not something `php -l` catches, only actually booting the class does.

    public function __construct()
    {
        $this->title = 'Hosts';
    }

    protected function hostPortalIsReadOnly(): bool
    {
        return false;
    }

    protected function denyHostPortalWriteWhenReadOnly(): void
    {
        if ($this->hostPortalIsReadOnly()) {
            abort(403, trans('admin.deny'));
        }
    }

    public function store()
    {
        $this->denyHostPortalWriteWhenReadOnly();

        return parent::store();
    }

    public function index(Content $content)
    {
        $content = $content->title(__($this->title));

        $content = $content->row(function ($row) {
            $row->column(12, $this->grid());
        })->row(view('admin.same_device_users_modal'));

        return parent::index($content);
    }

    public function show($id, Content $content)
    {
        $this->authorizeUser($id);

        return parent::show($id, $content
            ->title(__($this->title))
            ->body($this->detail($id)));
    }

    public function edit($id, Content $content)
    {
        $this->denyHostPortalWriteWhenReadOnly();
        $this->authorizeUser($id);

        return parent::edit($id, $content
            ->title(__($this->title))
            ->body($this->form()->edit($id)));
    }

    public function create(Content $content)
    {
        $this->denyHostPortalWriteWhenReadOnly();

        return parent::create($content
            ->title(__($this->title))
            ->body($this->form()));
    }

    public function update($id)
    {
        $this->denyHostPortalWriteWhenReadOnly();
        $this->authorizeUser($id);

        return parent::update($id);
    }

    protected function detail($id)
    {
        $show = new Show(User::findOrFail($id));

        $show->field('id', __('Id'));
        $show->field('uid', __('uid'));
        $show->field('avatar', __('avatar'))->image('', 200);
        $show->field('name', __('Name'));
        $show->field('flag', __('country'))->image('', 50);
        // the e-mail is the platform screen's alone (AgencyUserPortalTrait::hostScreenShowsContact())
        if ($this->hostScreenShowsContact()) {
            $show->field('email', __('Email'));
        }

        return $show;
    }
}

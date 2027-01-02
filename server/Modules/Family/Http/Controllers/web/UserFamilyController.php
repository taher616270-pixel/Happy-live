<?php

namespace Modules\Family\Http\Controllers\web;

use App\Admin\Controllers\MainController;
use App\Models\User;
use App\Support\KnownRelations;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Grid;
use Encore\Admin\Layout\Content;
use Illuminate\Support\Facades\Blade;

/**
 * The members of the families, one row per user: who is in which family and in what role. It is a list and a page of one member;
 * a user is created, edited and deleted on the users screen, not here.
 */
class UserFamilyController extends MainController
{
    public $permission_name = 'users-family';

    public $hiddenColumns = [
        'is_host',
        'status',
        'is_gold_id',
        'id',
        'email',
        'phone',
        'coin_balance',
        'gold',
        'diamond_balance',
        'actions',
    ];

    public function create(Content $content)
    {
        abort(404);
    }

    public function store()
    {
        abort(404);
    }

    public function edit($id, Content $content)
    {
        abort(404);
    }

    public function update($id)
    {
        abort(404);
    }

    public function destroy($id)
    {
        abort(404);
    }

    public function index(Content $content)
    {
        return $content
            ->title(__('Family Users'))
            ->row(function ($row) {
                $row->column(12, $this->grid());
            });
    }

    protected function grid()
    {
        $grid = new Grid(new User());
        $grid->model()
            ->select('users.*')
            ->leftJoin('family_user as fu', 'users.id', '=', 'fu.user_id')
            ->whereHas('family')
            ->whereHas('familyType', fn ($q) => $q->where('status', 1))
            ->with(['family', 'familyType'] + KnownRelations::of(User::class, ['profile' => fn ($p) => $p->select('id', 'user_id', 'avatar')]))
            ->orderByDesc('fu.user_type')
            ->orderByDesc('users.id');

        $grid->quickSearch();
        $grid->filter(function (Grid\Filter $filter) {
            $filter->expand();
            // users.family_id by its table: the screen joins family_user, which has a family_id too
            $filter->where(function ($query) {
                $query->where('users.family_id', (int) $this->input);
            }, __('Family'), 'family_id')->select(\Modules\Family\Support\FamilyFilterOptions::options());
            $filter->equal('familyType.user_type', __('type'))->select([2 => __('Owner'), 1 => __('family::admin.admin'), 0 => __('Member')]);
            $filter->where(function ($query) {
                $input = $this->input;
                $query->where('name', 'like', "%$input%")
                    ->orWhere('uid', 'like', "%$input%")
                    ->orWhereIn('users.id', app(\App\Contracts\DisplayId::class)->userIdsMatching((string) $input))
                    ->orWhere('email', 'like', "%$input%");
            }, __('User'))->placeholder(__('Search by name , UID and email'));
        });

        $grid->column('id', __('Id'));

        $grid->column('name', __('user'))->display(function () {
            return Blade::render('<x-panel.user-cell :user="$u" :href="$href" />', ['u' => $this, 'href' => admin_url('family-users/' . $this->id)]);
        });

        $grid->column('family_id', __('Family'))->display(function () {
            $family = $this->family;
            if (! $family) {
                return '';
            }

            return view('family::cells.family_link', ['href' => url('admin/families/' . $family->id), 'name' => $family->name])->render();
        });

        // a plain column: Encore resolves a dotted "relation.column" name only through a method written on the model, and the
        // relation is the families' own (registered from the provider)
        $grid->column('family_user_type', __('type'))->display(function () {
            $type = $this->familyType?->user_type;
            [$tone, $label] = match ((int) $type) {
                2 => ['warning', __('Owner')],
                1 => ['info', __('family::admin.admin')],
                default => ['neutral', __('Member')],
            };

            return Blade::render('<x-panel.badge :tone="$tone">{{ $label }}</x-panel.badge>', ['tone' => $tone, 'label' => $label]);
        });

        $grid->disableExport();
        $grid->disableCreateButton();

        // Encore calls the callback bound to the row-actions displayer, not to this controller: take the name here
        $permission = $this->permission_name;
        \App\Admin\Support\UserGridColumns::apply($grid, $permission, Admin::user());
        $grid->actions(function ($actions) use ($permission) {
            $actions->disableEdit();
            $actions->disableDelete();
            $model = $actions->row;
            \App\Admin\Support\UserRowActions::apply($actions, $model, $permission, Admin::user());
        });

        return $grid;
    }

    public function show($id, Content $content)
    {
        $user = User::whereHas('family')->with(['family', 'familyType'])->findOrFail($id);

        $content = $content->title(__('Family Users'))->row(view('family::member_header', ['user' => $user]));

        // panel_profile_tabs: the sections the features add to this screen (surface 'users-family'), one row each
        foreach (\App\Admin\Support\ProfileTabs::forSurface('users-family', Admin::user()) as $featureTab) {
            $content = $content->row(view('family::cells.tab_heading', ['label' => $featureTab['label']]))->row(function ($row) use ($featureTab, $user) {
                $row->column(12, ($featureTab['render'])($user, request()));
            });
        }

        return $content;
    }
}

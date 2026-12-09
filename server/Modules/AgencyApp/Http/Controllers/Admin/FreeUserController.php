<?php

namespace Modules\AgencyApp\Http\Controllers\Admin;

use App\Admin\Controllers\MainController;
use Carbon\Carbon;
use App\Models\User;
use Encore\Admin\Form;
use Encore\Admin\Grid;
use App\Helpers\Common;
use Encore\Admin\Layout\Row;
use Illuminate\Http\Request;
use Encore\Admin\Widgets\Box;
use App\Admin\Presenters\UserPresenter;
use App\Admin\Widgets\InfoBox;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Widgets\Table;
use App\Admin\Widgets\Table as TableWidget;
use Illuminate\Validation\Rule;
use Encore\Admin\Layout\Content;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Session;
use Encore\Admin\Auth\Permission;
// use Encore\Admin\Actions\Response;

class FreeUserController extends MainController
{
    use \Modules\AgencyApp\Http\Controllers\Admin\Concerns\SharedUserListScreen;

    public $permission_name = 'free-users';
    public $hiddenColumns = [
        'is_host',
        'status',
        'is_gold_id',
        'id',
        'email',
        'phone',
        'coin_balance',
        'diamond_balance',
        'actions'
    ];
    /**
     * Title for current resource.
     *
     * @var string
     */
    protected $title;

    public function index(Content $content)
    {
        // if (!Admin::user()->can('*')) {
        //     Permission::check('browse-users');
        // }

        return $content
            ->title(__($this->title))
            ->row(function ($row) {
                $row->column(12, $this->grid());
            });
    }

    protected function grid()
    {
        $grid = new Grid(new User());
        $haveCoins = (request()->have_coins == 1);
        // one query per relation for the page, not per row: the user card reads the profile, the "user Active" modal the counts
        // and the live time, and the owner room serialises its visitors (Room::count_room_socket)
        $grid->model()->with(['ownerRoom.roomVisitors', 'profile', 'liveTime', 'userSetting'])->withCount(\App\Support\KnownRelations::of(User::class, ['reals', 'moments']));
        $grid->model()->with(['targets' => function ($q) {
            $q->orderBy('created_at', 'desc');
        }]);

        // free: a host in no agency (users.agency_id), whatever else he owns
        $grid->model()->where(fn ($q) => $q->where('agency_id', 0)->orWhereNull('agency_id'));
        // a user with no family (the column is the families' feature's: without it every user is free of one)
        if (\App\Support\SchemaProbe::hasColumn('users', 'family_id')) {
            $grid->model()->where(function ($query) {
                $query->whereNull('family_id')->orWhere('family_id', 0);
            });
        }

        $grid->model()->orderByDesc('id');
        // }
        $grid->quickSearch(\App\Admin\Support\UserSearch::quick())->placeholder(\App\Admin\Support\UserSearch::placeholder());
        $grid->filter(function (Grid\Filter $filter) {
            $filter->expand();
            $filter->column(1 / 2, function ($filter) {
                app(\App\Admin\Support\UserGridFilters::class)->apply($filter, 'free-users');

            });
        });
        if ($haveCoins) {
            $grid->column('coin_balance', __('coins'))->display(function ($value) {
                return number_format($value);
            });
        }

        $grid->column('name', __('user'))
            ->display(function () {
                return app(UserPresenter::class)->adminUserCard($this);
            });

        $grid->column('reals.user_id', __('user Active'))->modal(__('user Active'), function ($model) {

            $results = [
                __('reel count') => $this->reals_count ?? 0,
                __('moment_count') => $this->moments_count ?? 0,
                __('total_days') => $this->total_days ?? 0,
                __('total_hours') => $this->liveTime->sum("hours") ?? 0,
            ];

            return new Table([__('Field Name'), __('Value')], $results);
        });

        // $grid->column('total_charge_level', __('agencyapp::admin.charge_level'));
        $grid->column('target', __('target'))->expand(function ($model) {

            $agencyId = $model->agency_id;
            $targets = $model->targets
                ->filter(fn ($target) => $agencyId !== null && $target->agency_id == $agencyId)
                ->sortByDesc('created_at')
                ->values()
                ->map(function ($target) {
                $data = (is_string($target->extras) ? json_decode($target->extras, true) : $target->extras);

                $moment_upload = $data['moment']['upload'] ?? '';
                $moment_likes = $data['moment']['likes'] ?? '';
                $moment_comments = $data['moment']['comments'] ?? '';

                // For "reel"
                $reel_upload = $data['reel']['upload'] ?? '';
                $reel_likes = $data['reel']['likes'] ?? '';
                $reel_comments = $data['reel']['comments'] ?? '';

                // Combine moment fields
                $moment_info = "Upload: {$moment_upload} | Likes: {$moment_likes} | Comments: {$moment_comments}";

                // Combine reel fields
                $reel_info = "Upload: {$reel_upload} | Likes: {$reel_likes} | Comments: {$reel_comments}";
                $target =
                    [
                        'id' => $target->id,
                        'add_month' => $target->add_month . '/' . $target->add_year,
                        'target_usd' => $target->target_usd,
                        'target_agency_share' => $target->target_agency_share,
                        'user_diamonds' => $target->user_diamonds,
                        'user_hours' => $target->user_hours,
                        'user_days' => $target->user_days,
                        'moment' => $moment_info,
                        'real' => $reel_info,
                        'user_obtain' => $target->user_obtain,
                        'updated_at' => $target->updated_at,
                    ];

                return $target;
            });

            return new \App\Admin\Widgets\Table(
                [
                    'ID',
                    __('month') . '/' . __('year'),
                    __('usd') . ' ' . __('deserved') . '(%)',
                    __('agency share') . '(%)',
                    __('user diamonds'),
                    __('user hours'),
                    __('user days'),
                    __('moment'),
                    __('real'),
                    __('user obtain'),
                    __('at time'),
                ],
                $targets->toArray()
            );
        });
        $deviceCounts = [];
        $devicePeers = [];
        $deviceAccounts = [];
        $deviceAccountUsers = [];
        // the two "same device" modals are drawn for every row: they are answered from one query per page, not one per row
        $grid->model()->collection(function ($collection) use (&$deviceCounts, &$devicePeers, &$deviceAccounts, &$deviceAccountUsers) {
            $tokens = $collection->pluck('device_token')
                ->filter(fn ($t) => !is_null($t) && $t !== '')
                ->unique()
                ->values();
            if ($tokens->isNotEmpty()) {
                $devicePeers = User::select(array_merge(['name', \App\Support\Identity\UserNumber::selectColumn(), 'device_token'], \App\Admin\Support\UserPeerCells::columns()))
                    ->whereIn('device_token', $tokens->all())
                    ->whereNotNull('device_token')
                    ->get()
                    ->groupBy('device_token')
                    ->all();
                $deviceCounts = array_map(fn ($peers) => $peers->count(), $devicePeers);

                $onDevices = app(\App\Support\Accounts\AccountLinks::class)->linksOnDevices($tokens->all());
                $deviceAccounts = $onDevices['links'];
                $deviceAccountUsers = $onDevices['users'];
            }
            return $collection;
        });
        $grid->column('custom_button2', __('Accounts number'))->display(function () use (&$deviceCounts) {
            $device_token = $this->device_token;
            if (is_null($device_token) || $device_token === '') {
                return 0;
            }
            return $deviceCounts[$device_token] ?? 0;
        })->modal(__('Other Accounts on the same device'), function ($model) use (&$devicePeers) {
            $users = collect($devicePeers[$this->device_token] ?? []);
            $filteredUsers = $users->map(function ($user) {
                return array_map('e', $user->only(array_merge(["name", "uid"], \App\Admin\Support\UserPeerCells::columns())));
            });
            return new Table(array_merge([__('Name'), __('uid')], \App\Admin\Support\UserPeerCells::headers()), $filteredUsers->toArray());
        });

        $grid->column('custom_button3', __('Change account'))->modal(__('Other accounts on the same device'), function ($model) use (&$deviceAccounts, &$deviceAccountUsers) {
            $users = collect($deviceAccounts[$this->device_token] ?? []);
            $parentUserIds = $users->pluck('parent_user_id');
            $childUserIds = $users->pluck('child_user_id');

            $allIds = $parentUserIds->merge($childUserIds)->unique()->values()->all();
            $userId = $this->id;
            $filteredIds = array_filter($allIds, function ($id) use ($userId) {
                return $id != $userId;
            });
            $filteredIds = array_values($filteredIds);
            $users = collect($filteredIds)->map(fn ($id) => $deviceAccountUsers[$id] ?? null)->filter()->values();
            $filteredUsers = $users->map(function ($user) {
                return array_map('e', $user->only(array_merge(["name", "uid"], \App\Admin\Support\UserPeerCells::columns())));
            });
            return new Table(array_merge([__('Name'), __('uid')], \App\Admin\Support\UserPeerCells::headers()), $filteredUsers->toArray());
        });

        $grid->disableExport();
        $appEnv = config('app.env');
        if ($appEnv == 'production') $grid->disableCreateButton();

        $this->extendGrid($grid);
        // Encore calls the callback bound to the row-actions displayer, not to this controller: take the name here
        $permission = $this->permission_name;
        \App\Admin\Support\UserGridColumns::apply($grid, $permission, Admin::user());
        $grid->actions(function ($actions) use ($permission) {
            $model = $actions->row;

            // the features' buttons only: the old "Status User" form switched the wallet's earnings transfer (a feature's setting) and
            // posted can_play=0 with it, so every save also took the games away from the user (owner 10-24 item 16)
            \App\Admin\Support\UserRowActions::apply($actions, $model, $permission, Admin::user());
        });

        return $grid;
    }

    public function show($id, Content $content)
    {
        return $content->row(function ($row) use ($id) {
            $user = User::findOrFail($id);

            $type = $user->type_user;
            $userType = match ($type) {
                0 => __("User"),
                1 => __("Host"),
                2 => __("Host Agent"),
                3 => __("Shipping Agent"),
                4 => __("Resort & Shipping Agent"),
                5 => __("Admin"),
                default => $type,
            };

            // Info Boxes
            $row->column(12, function ($column) use ($user, $userType) {
                $column->row(view('admin.grid.users.show', compact('user')));

                $column->row(function ($row) use ($user, $userType) {
                    // the boxes of the features (the wallet's balance, ...): each feature registers its own through the profile.chip slot
                    foreach (collect(\App\Admin\Support\PanelSlots::all('profile.chip'))->sortBy(fn ($c) => $c['order'] ?? 100) as $chip) {
                        if (isset($chip['visible']) && ! ($chip['visible'])()) {
                            continue;
                        }
                        $row->column(2, new InfoBox(__($chip['label']), 'dollar', 'green', '?type=balance_details', ($chip['value'])($user)));
                    }
                    $row->column(2, new InfoBox(__('Level'), 'star', 'orange', '?type=balance_details', \App\Support\FeatureCalls::call('levels.card', ['sender_level' => 0], 'center', $user)['sender_level']));
                    $row->column(2, new InfoBox(__('Worth'), 'dollar', 'blue', '?type=balance_details', \App\Support\FeatureCalls::call('levels.card', ['receiver_level' => 0], 'center', $user)['receiver_level']));
                    $row->column(2, new InfoBox(__('Coins'), 'database', 'yellow', '?type=balance_details', $user->coin_balance));
                    $row->column(2, new InfoBox(__('Type'), '', 'green', '?type=balance_details', $userType ?? ''));
                });
            });

            $row->column(12, function ($column) use ($user) {
                // panel_profile_tabs: every tab of this screen is a feature's (surface 'free-users'): reals and moments first (order 1, 2), then
                // packs, vips ... (owner-approved order). They are the kit's tabs; each body is drawn with the page.
                $tabs = [];
                foreach (\App\Admin\Support\ProfileTabs::forSurface('free-users', Admin::user()) as $featureTab) {
                    $body = ($featureTab['render'])($user, request());
                    $tabs[] = [
                        'id' => 'free-profile-' . $featureTab['key'],
                        'label' => $featureTab['label'],
                        'body' => $body instanceof \Illuminate\Contracts\Support\Renderable ? $body->render() : (string) $body,
                    ];
                }

                if ($tabs !== []) {
                    $column->append(\Illuminate\Support\Facades\Blade::render(<<<'BLADE'
                        <x-panel.tabs :label="__('User')">
                            @foreach ($tabs as $t)
                                <x-panel.tab :pane="$t['id']" :active="$loop->first">{{ $t['label'] }}</x-panel.tab>
                            @endforeach
                        </x-panel.tabs>
                        @foreach ($tabs as $t)
                            <div id="{{ $t['id'] }}" @unless ($loop->first) hidden @endunless>{!! $t['body'] !!}</div>
                        @endforeach
                        BLADE, ['tabs' => $tabs]));
                }
            });
        });
    }
}

<?php

namespace Modules\Family\Http\Controllers\web;

use App\Admin\Controllers\MainController;
use App\Admin\Presenters\UserPresenter;
use App\Helpers\Common;
use App\Models\Config;
use Modules\Family\Entities\Family;
use Modules\Family\Entities\FamilyUser;
use App\Models\User;
use App\Services\AppFeatureService;
use App\Support\KnownRelations;
use Carbon\Carbon;
use Encore\Admin\Auth\Permission;
use Encore\Admin\Controllers\HasResourceActions;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Form;
use Encore\Admin\Grid;
use Encore\Admin\Layout\Content;

class FamilyController extends MainController
{

    public function store()
    {
        Permission::check('create-' . $this->permission_name);

        return parent::store();
    }
    use HasResourceActions;

    public $permission_name = 'families';
    public $hiddenColumns = [];

    public function __construct()
    {
        (new AppFeatureService)->validateStatusEnable("families");
    }

    public function index(Content $content)
    {
        return parent::index($content
            ->title(trans('families'))
            ->body($this->grid()));
    }

    public function edit($id, Content $content)
    {
        return parent::edit($id, $content
            ->title(trans('families'))
            ->body($this->form()->edit($id)));
    }

    public function create(Content $content)
    {
        return parent::create($content
            ->title(trans('families'))
            ->body($this->form()));
    }

    /**
     * Make a grid builder.
     *
     * @return Grid
     */
    protected function grid()
    {
        $grid = new Grid(new Family);
        $countryID = Common::filteredAreaIds();

        $familyPrice = Common::getConfig('family_price');
        if (!is_numeric($familyPrice) || (float) $familyPrice <= 0) {
            $grid->header(function () {
                return \Illuminate\Support\Facades\Blade::render(
                    '<x-panel.alert id="family-price-not-set" tone="danger"><strong>{{ __("The family price is not set.") }}</strong> {{ __("Creating a family is closed for every user until a price is saved in Family Settings.") }}</x-panel.alert>'
                );
            });
        }

        $grid->filter(function (Grid\Filter $filter) {
            $filter->expand();
            $filter->disableIdFilter();
            $filter->equal('id', __('ID'));
            $filter->column(1 / 2, function ($filter) {
                $filter->where(function ($query) {
                    $query->whereHas('owner', function ($subQuery) {
                        $subQuery->where('uid', 'like', "%{$this->input}%");
                    });
                }, __('UID'), 'uid')->placeholder(__('search for host by UID'));
            });

            $filter->column(1 / 2, function ($filter) {
                $filter->where(function ($query) {
                    if ($date = request('date')) {
                        $dateEn = Carbon::parse(convertArabicToEnglishNumbers($date))->endOfDay();
                        $query->whereDate('created_at', $dateEn);
                    }
                }, __('created_at'), 'date')->date();
            });
        });
        $grid->model()
            ->select(['id', 'name', 'image', 'user_id', 'num', 'total_diamond', 'created_at'])
            ->when($countryID, fn($q) => $q->whereHas('owner', fn($q) => $q->whereIn('country_id', $countryID)))
            ->withCount([
                'allMembers as members_count_cached',
                'admins as admins_count_cached'
            ])
            ->with([
                'owner' => fn ($o) => $o->select('id', 'name', 'uid')->with(KnownRelations::of(User::class, [
                    'profile' => fn ($p) => $p->select('id', 'user_id', 'avatar'),
                    'country',
                    'senderLevel',
                    'receiverLevel',
                ])),
            ])
            ->orderByDesc('id');

        $grid->column('image', __('family'))->display(function ($image) {
            $name = mb_convert_encoding($this->name, 'UTF-8', 'UTF-8');

            if (mb_strlen($name) > 50) {
                $name = mb_substr($name, 0, 50) . ' ...';
            }

            if (strlen($name) > 50) {
                $name = substr($name, 0, 50) . ' ...';
            }

            $cleanName = preg_replace('/[\x00-\x1F\x7F]/u', '', $name);

            $defaultImage = asset("images/family.jpg");
            $url = $image ? getImagePath($image) : $defaultImage;

            if (!isImageExists($url)) {
                $url = $defaultImage;
            }

            return view('family::cells.family', ['href' => url("admin/families/{$this->id}"), 'img' => $url, 'name' => $cleanName, 'id' => $this->id])->render();
        });

        $grid->column('nameUser', __('user'))->display(function () {
            return \Illuminate\Support\Facades\Blade::render('<x-panel.user-cell :user="$u" />', ['u' => $this->owner]);
        });

        $grid->column('num', __('number of people'))->display(function ($value) {
            // the count leaves the owner out
            $count = max(0, ($this->members_count_cached ?? 0) - 1);
            return $count . '/' . $value;
        });
        // the three are worked out from the family level (Family accessors), not columns: the grid row carries no value for them.
        // The level names are read once for the page (one translation lookup), not once per row.
        $levelNames = null;
        $levelName = function (Family $family) use (&$levelNames): string {
            $levelNames ??= \App\Support\I18n\Translated::many(Family::levels(), 'name');

            return $levelNames[$family->getLevelMax()?->getKey()] ?? '';
        };
        $grid->column('num_admins', __('number of admins'))->display(function () {
            return $this->admins_count_cached . '/' . $this->num_admins;
        });
        $grid->column('max_level', __('level'))->display(function () use ($levelName) {
            return e($levelName($this));
        });
        $grid->column('max_exp', __('exp'))->display(function () {
            return (int) $this->max_exp;
        });
        $grid->column('created_at', __('created_at'));

        $this->extendGrid($grid);
        $grid->disableExport();
        return $grid;
    }

    /**
     * Make a show builder.
     *
     * @param mixed $id
     * @return Content
     */

    public function show($id, Content $content)
    {
        $type = is_array(request('type')) ? null : request('type');
        $year = request('year') ?? Carbon::now()->year;
        $month = request('month') ?? Carbon::now()->month;

        $family = Family::with(['owner' => fn ($o) => $o->select('id', 'name', 'uid')->with(KnownRelations::of(User::class, ['profile' => fn ($p) => $p->select('id', 'user_id', 'avatar')]))])
            ->findOrFail($id);

        $familyLevel = $family->level;

        $familyMembers = FamilyUser::where('family_id', $family->id)
            ->where('status', 1)
            ->with(['user' => fn ($u) => $u->select('id', 'name', 'uid')->with(KnownRelations::of(User::class, ['profile' => fn ($p) => $p->select('id', 'user_id', 'avatar')]))])
            ->when($type !== null, fn($q) => $q->where('user_type', $type))
            ->orderByDesc('user_type')
            ->paginate(10, ['*'], 'member_page');

        $familyUserIds = FamilyUser::where('family_id', $family->id)
            ->where('status', 1)
            ->pluck('user_id');

        // the monthly targets belong to the agencies feature: the tab exists only when that feature gave the users their `targets`
        $memberTargets = ! (new User)->isRelation('targets') ? null : User::whereIn('id', $familyUserIds)
            ->whereHas('targets', function ($query) use ($family, $month, $year) {
                $query->where('add_month', $month)
                    ->where('add_year', $year);
            })
            ->with(['targets' => function ($query) use ($family, $month, $year) {
                $query->where('add_month', $month)
                    ->where('add_year', $year);
            }, 'profile:id,user_id,avatar'])
            ->paginate(10, ['*'], 'target_page');

        return parent::show($id, $content->title(__('family profile'))
            ->view('family::family_profile', compact('family', 'familyMembers', 'familyLevel', 'memberTargets', 'month', 'year')));
    }

    private function memberAnswer(bool $ok, string $message, int $status = 200)
    {
        if (request()->expectsJson()) {
            return response()->json(['status' => $ok, 'message' => $message], $status);
        }
        admin_toastr($message, $ok ? 'success' : 'error');

        return back();
    }

    public function kickMember($id)
    {
        if (!Admin::user()->can('*')) {
            Permission::check('delete-' . $this->permission_name);
        }

        $familyUser = FamilyUser::findOrFail($id);

        if ($familyUser->user_type == 2) {
            return response()->json([
                'status' => false,
                'message' => __('This User is the host Of family can\'t delete it go to remove family first'),
            ], 403);
        }

        User::where('id', $familyUser->user_id)->update(['family_id' => null]);
        $familyUser->delete();

        return $this->memberAnswer(true, __('done'));
    }

    public function toggleAdmin($id)
    {
        if (!Admin::user()->can('*')) {
            Permission::check('edit-' . $this->permission_name);
        }

        $familyUser = FamilyUser::findOrFail($id);

        if ($familyUser->user_type == 2) {
            return $this->memberAnswer(false, __('Cannot change the owner role'), 403);
        }

        $familyUser->user_type = $familyUser->user_type == 1 ? 0 : 1;
        $familyUser->save();

        return $this->memberAnswer(true, __('done'));
    }

    /**
     * Make a form builder.
     *
     * @return Form
     */
    protected function form()
    {
        $form = new Form(new Family);
        $this->disableFormTools($form);

        if ($form->isEditing()) {
            $form->display('id', __('ID'));
        }
        $form->text('name', __('name'))->rules('required');
        $form->text('introduce', __('introduce'));
        $form->text('notice', __('notice'));
        $form->image('image', __('image'));
        $form->text('num', __('number of people'))->rules('nullable|integer|min:1|max:10000')->default('20');
        $form->select('user_id', __('user id'))->options(function ($value) {
            $ops2 = [];
            foreach (User::Where('id', $value)->get() as $user) {
                $ops2[$user->id] = $user->uid . '_' . $user->name;
            }
            return $ops2;
        })->ajax('/api/search/users4', 'id', 'name')->rules('required');

        $form->saving(function (Form $form) {
            // the number of people is optional: a blank box is the default size, never an empty value
            if (trim((string) $form->num) === '') {
                $form->num = 20;
            }

            // one family per user: the chosen owner is not in, or the owner of, another one
            $ownerId = (int) request()->user_id;
            $thisFamily = (int) $form->model()->id;
            $taken = FamilyUser::where('user_id', $ownerId)->where('status', 1)->where('family_id', '!=', $thisFamily)->exists()
                || Family::where('user_id', $ownerId)->where('id', '!=', $thisFamily)->exists();
            if ($taken) {
                $error = new \Illuminate\Support\MessageBag(['title' => __('Family'), 'message' => __('this user already belongs to a family')]);

                return back()->withInput()->with(compact('error'));
            }

            $oldOwnerFamily = $form->model()->user_id;
            $newOwnerFamily = request()->user_id;
            if ($form->model()->exists && ($oldOwnerFamily != $newOwnerFamily)) {
                User::where('id', $form->model()->user_id)->update(['family_id' => 0]);
                FamilyUser::where([
                    'user_id' => $form->model()->user_id,
                    'family_id' => $form->model()->id,
                    'user_type' => 2,
                    'status' => 1,
                ])->delete();
            }
        });
        $form->saved(function (Form $form) {
            $checkFamilyUser = FamilyUser::where([
                'user_id' => $form->model()->user_id,
                'family_id' => $form->model()->id,
                'user_type' => 2,
                'status' => 1,
            ])->exists();
            if (!$checkFamilyUser) {
                User::where('id', $form->model()->user_id)->update(['family_id' => $form->model()->id]);
                FamilyUser::create([
                    'user_id' => $form->model()->user_id,
                    'family_id' => $form->model()->id,
                    'user_type' => 2,
                    'status' => 1,
                ]);
            }
        });

        return $form;
    }

    public function familySettings(Content $content)
    {

        if (!Admin::user()->can('*')) {
            Permission::check('browse-' . 'family-setting');
        }
        $config = Config::whereIn('name', [
            'family_price',
        ])->pluck('value', 'name')->toArray();
        return $content->title(trans('Family Settings'))->view('family::familiesSettings', [
            'config' => $config,

        ]);
    }
}

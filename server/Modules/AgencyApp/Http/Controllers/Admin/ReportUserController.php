<?php

namespace Modules\AgencyApp\Http\Controllers\Admin;


use Encore\Admin\Auth\Permission;
use Modules\Wallet\Enum\UserCoinLogType;
use Modules\Wallet\Helpers\UserCoinLogHelper;
use Modules\Wallet\Services\Ledger\AdminBalanceAdjustment;
use App\Models\User;
use App\Support\UserColumns;
use Encore\Admin\Form;
use Encore\Admin\Grid;
use Encore\Admin\Show;
use App\Helpers\Common;
use Illuminate\Support\Facades\DB;
use Encore\Admin\Layout\Content;
use App\Admin\Presenters\UserPresenter;
use Encore\Admin\Facades\Admin;
use App\Admin\Controllers\MainController;

class ReportUserController extends MainController
{

    public function store()
    {
        Permission::check('create-' . $this->permission_name);

        return parent::store();
    }
    /**
     * Title for current resource.
     *
     * @var string
     */

    public $permission_name = 'host-agencies-report';

    /**
     * The balance columns this screen may move, and the only names
     * applyBalanceAdjustments() will ever splice into SQL.
     *
     * Every one of them is written concurrently by live traffic - gifts,
     * redemptions, rewards, salaries - which is what makes an absolute write
     * from a page rendered minutes ago a money press rather than an edit.
     *
     * Fewer here than the seventeen UserSettingController converted in
     * 8641570: this form is an older copy and never bound exchange_diamonds,
     * total_points, total_charge_coins or sub_charger_coins. The list is the
     * set of balance columns this form actually renders, checked against the
     * schema, rather than the other screen's list transplanted.
     */
    private const ADJUSTABLE_BALANCES = [
        'coin_balance',
        'diamond_balance',
        'room_coins',
        'points',
        'old_usd',
        'target_usd',
        'target_token_usd',
        'monthly_diamond_send',
        'total_diamond_send',
        'total_diamond_received',
    ];

    /**
     * Of those, the ones where a fraction is a real value rather than a typo.
     * The USD columns hold money.
     * Everything else counts whole units - and `diamond_balance` and `room_coins`
     * are BIGINT UNSIGNED, where a negative result is an error
     * rather than a wrong number.
     */
    private const FRACTIONAL_BALANCES = [
        'old_usd',
        'target_usd',
        'target_token_usd',
    ];

    /**
     * Coin balances an admin only takes from (owner 11-12: coins come in through a charge at the coin price, never by
     * typing a bigger number). `coin_balance` is typed as a deduction (AdminBalanceAdjustment::deductionDelta); these
     * keep their signed field and an increase is refused with 422 before anything is read or written.
     */
    private const DEDUCT_ONLY_BALANCES = [
        'room_coins',
    ];

    public const INCREASE_REFUSED_CODE = 'balance_increase_refused';

    /**
     * Columns on this form that the runtime owns and an operator does not.
     *
     * Same defect as the balance columns above, same cause: the page is a
     * snapshot with a Save button, so a repost restores whatever the row held
     * when it was drawn over whatever has happened since. What differs is that
     * these three have no correction channel to preserve - nobody ever
     * legitimately types them here - so they are pinned outright rather than
     * turned into deltas. All three measured on the real route on 2026-09-15,
     * in ReportUserFormWriteTest.
     *
     *   remember_token
     *       Not a race but an unconditional wipe. The column is in
     *       User::$hidden, so laravel-admin's field never receives it and the
     *       input renders EMPTY no matter what the row holds - every save,
     *       from every admin, wrote NULL over it. It is also writable from a
     *       hand-edited POST, which is a planted session.
     *
     *   now_room_uid
     *       The live presence marker, and the only gate on the app's "in a
     *       room" state that the room ban actions resolve a room by. Both
     *       directions reproduced: a save clears the marker of a user sitting
     *       in a room, and - worse - resurrects one for a user who has left.
     *       Nothing re-reads it; only the next enter or exit rewrites it.
     *
     *   family_id
     *       A mirror of the family_users pivot, not the record. Every
     *       legitimate change writes both sides in one place; a bare number
     *       here moves only the mirror, producing a member of a family with no
     *       membership row. The editor that does it correctly already exists.
     */
    private const RUNTIME_OWNED = [
        // what a user wears: WearService is the only writer of users.dress_N (#643); a posted value is dropped, not written
        'dress_1',
        'dress_2',
        'dress_3',
        'dress_4',
        'remember_token',
        'now_room_uid',
        'family_id',
        // the membership and the roles (owner 11-14): an agency changes through its screens (the membership closes the month's salary and
        // keeps an owner a host in his own agency), and users.type_user / is_host are labels written by UserRoles::sync
        'agency_id',
        'is_host',
        'type_user',
    ];

    public function index(Content $content)
    {
        // a year or month that is not one is dropped with a word to the admin, never a 500 (Mariam 11-21)
        \Modules\AgencyApp\Support\TargetMonth::panelFilter(request());
        return parent::index($content
            ->title(trans('Hosts Reports'))
            ->body($this->grid()));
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
            ->title(trans('Hosts Reports'))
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
        return parent::edit($id, $content
            ->title(trans('Hosts Reports'))
            ->body($this->form()->edit($id)));
    }

    /**
     * Create interface.
     *
     * @param Content $content
     * @return Content
     */
    public function create(Content $content)
    {
        return parent::create($content
            ->title(trans('Hosts Reports'))
            ->body($this->form()));
    }

    /**
     * Make a grid builder.
     *
     * @return Grid
     */
    protected function grid()
    {
        // a year or month that is not one is dropped with a word to the admin, never a 500 (Mariam 11-21)
        \Modules\AgencyApp\Support\TargetMonth::panelFilter(request());
        $grid = new Grid(new User());
        $countryID = Common::filteredAreaIds();

        $year = request('year');
        $month = request('month');

        $grid->model()->with([
                'profile',
                'agency',
                'country',
                'userSetting',
                'senderLevel',
                'receiverLevel',
                'monthlyDiamondReceive',
            ])
            ->when($year && $month, function ($q) use ($year, $month) {
                $q->withCount(\App\Support\KnownRelations::of(User::class, [
                    'reals as reals_count' => fn($q) => $q->whereMonth('created_at', $month)->whereYear('created_at', $year),
                    'moments as moments_count' => fn($q) => $q->whereMonth('created_at', $month)->whereYear('created_at', $year),
                ]))->withSum(['liveTime as live_hours' => fn($q) => $q->whereMonth('created_at', $month)->whereYear('created_at', $year)], 'hours');
            }, function ($q) {
                $q->withCount(\App\Support\KnownRelations::of(User::class, ['reals', 'moments']))
                  ->withSum('liveTime', 'hours');
            })
            ->when($countryID, fn($q) => $q->whereIn('country_id', $countryID));

        $grid->disableRowSelector();
        $grid->filter(function (Grid\Filter $filter) {
            $filter->expand();
            $filter->disableIdFilter();

            $filter->where(function ($query) {
                //   $year = Request::input('year');

            }, __('Year'), 'year')->integer()->default(now()->year);
            $filter->where(function ($query) {
                //  $month = Request::input('month');

            }, __('Month'), 'month')->integer()->default(now()->month);

            $filter->column(1 / 2, function ($filter) {
                $filter->equal('agency_id', __('agency'))->select(\Modules\AgencyApp\Support\AgencyFilterOptions::withOwner());
            });
        });
        if (!request('agency_id')) {
            // Prevent any records from showing
            $grid->model()->whereRaw('1 = 0');
        }
        if (request('agency_id')) {

            $grid->column('id', __('Id'));
            $grid->column('name', __('user'))->display(function () {
                if (request()->filled('_export_')) {
                    return ($this->name ?? '') . " (UID: " . ($this->uid ?? '') . ")";
                }
                return app(UserPresenter::class)->adminUserCard($this);
            });

            $grid->column('total_days', __('total_days'))->display(function () {
                $image = asset('images/day.jpg');
                if (request()->year == null && request()->month == null) {
                    $days = $this->total_days;
                } else {
                    // the days of the filtered month with more than one mic hour: the voice rooms answer (0 without them)
                    $days = app(\Modules\AgencyApp\Support\MicHours::class)->qualifiedDaysInMonth((int) $this->id, (int) request()->year, (int) request()->month, 1.0, true);
                }
                if (request()->filled('_export_')) {
                    return $days;
                }
                return "<span style='color:var(--success); font-weight: bold;'>{$days}</span>";
            });
            $grid->column(__('reals_count'))->display(function () {
                $count = $this->reals_count ?? 0;
                if (request()->filled('_export_')) {
                    return $count;
                }
                return \Illuminate\Support\Facades\Blade::render('<x-panel.badge tone="warning">{{ $count }}</x-panel.badge>', ['count' => $count]);
            });
            $grid->column(__('moment_count'))->display(function () {
                $count = $this->moments_count ?? 0;
                if (request()->filled('_export_')) {
                    return $count;
                }
                return "<span style='color:var(--warning); font-weight: bold;'>{$count}</span>";
            });
            $grid->column(__('total_hours'))->display(function () {
                $count = $this->live_hours ?? 0;
                if (request()->filled('_export_')) {
                    return $count;
                }
                return "<span style='color:var(--danger); font-weight: bold;'>{$count}</span>";
            });

            $grid->column(__('Filtered earnings'))->display(function () {
                $usd =  request()->year == null && request()->month == null ? $this->salary : $this->getSalary(request()->month, request()->year);
                if (request()->filled('_export_')) {
                    return $usd;
                }
                $image = asset('images/dollar.jpg'); // Adjust path as needed
                return "<div style='display: flex; align-items: center; '>

                        <span>{$usd}</span>
                          <img src='{$image}' alt='USD' width='20' height='20'>
                    </div>";
            });

            $grid->column(__('Current Earnings'))->display(function () {
                $usd =  $this->salary;
                if (request()->filled('_export_')) {
                    return $usd;
                }
                $image = asset('images/dollar.jpg'); // Adjust path as needed
                return "<div style='display: flex; align-items: center; '>

                        <span>{$usd}</span>
                          <img src='{$image}' alt='USD' width='20' height='20'>
                    </div>";
            });
        }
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
        $show = new Show(User::findOrFail($id));

        // a column another feature adds to users is shown only where that feature is installed (self::present())
        foreach ([
            'id' => __('Id'),
            'name' => __('Name'),
            'email' => __('Email'),
            'email_verified_at' => __('Email verified at'),
            'created_at' => __('Created at'),
            'updated_at' => __('Updated at'),
            'phone' => __('Phone'),
            'google_id' => __('Google id'),
            'huawei_id' => __('Huawei id'),
            'facebook_id' => __('Facebook id'),
            'coin_balance' => __('Coin balance'),
            'diamond_balance' => __('Coins'),
            'room_coins' => __('Room coins'),
            'is_leader' => __('Is leader'),
            'is_sign' => __('Is sign'),
            'status' => __('Status'),
            'is_first_login' => __('Is points first'),
            'online_time' => __('Online time'),
            'dress_1' => __('Dress 1'),
            'dress_2' => __('Dress 2'),
            'dress_3' => __('Dress 3'),
            'dress_4' => __('Dress 4'),
            'mykeep' => __('Mykeep'),
            'system' => __('System'),
            'channel' => __('Channel'),
            'img_1' => __('Img 1'),
            'points' => __('Points'),
            'device_token' => __('Device token'),
            'scale' => __('Scale'),
            'now_room_uid' => __('Now room uid'),
            'bio' => __('Bio'),
            'agency_id' => __('Agency id'),
            'is_host' => __('Is host'),
            'whatsapp' => __('Whatsapp'),
            'old_usd' => __('Old usd'),
            'target_usd' => __('Target usd'),
            'target_token_usd' => __('Target token usd'),
            'uid' => __('UID'),
            'is_gold_id' => __('Is gold id'),
            'notification_id' => __('Notification id'),
            'vip' => __('Vip'),
            'sub_sender_level' => __('Sub sender level'),
            'sub_receiver_level' => __('Sub receiver level'),
            'sub_sender_num' => __('Sub sender num'),
            'sub_receiver_num' => __('Sub receiver num'),
            'salary' => __('Earnings'),
            'monthly_diamond_send' => __('Monthly diamond send'),
            'total_diamond_send' => __('Total diamond send'),
            'monthly_diamond_received' => __('Monthly diamond received'),
            'total_diamond_received' => __('Total diamond received'),
            'sender_level' => __('Sender level'),
            'received_level' => __('Received level'),
            'type_user' => __('Type user'),
            'is_manger' => __('Is manager'),
            'apple_id' => __('Apple id'),
            'today_days' => __('Today days'),
            'monthly_days' => __('Monthly days'),
            'total_days' => __('Total days'),
            'lang' => __('Lang'),
            'lan' => __('Lan'),
            'unread_count_message' => __('Unread count message'),
            'country_id' => __('Country id'),
            'deleted_at' => __('Deleted at'),
            'current_app_version' => __('Current app version'),
        ] as $column => $label) {
            if (self::present($column)) {
                $show->field($column, $label);
            }
        }

        return $show;
    }

    /**
     * Make a form builder.
     *
     * Three fields are gone from this list because `users` has no such column
     * and saving them threw, every time, for every admin:
     *
     *   monthly_diamond_received  dropped from users by
     *       2025_08_28_083440 and replaced by the monthly_diamond_receives
     *       table. User::setMonthlyDiamondReceivedAttribute() intercepts the
     *       name and calls increment() on that table, so the empty string this
     *       field rendered arrived as
     *       InvalidArgumentException: Non-numeric value passed to increment
     *       method - before a single column was written. The mutator fires
     *       whether or not the column exists, so no schema anywhere escapes it.
     *
     *   lang, current_app_version
     *       never created by any migration. With the first crash out of the
     *       way the save reached MySQL and died there instead:
     *       SQLSTATE[42S22] Unknown column 'lang' in 'field list'.
     *
     * Reproduced on 2026-09-15 by scraping the rendered edit page and POSTing
     * it back unchanged: HTTP 500. This screen could not save anything, which
     * is the only reason the balance and runtime-column defects above had
     * never fired - removing these three on their own would have armed all
     * twenty at once. bb8763f2 predicted that; ReportUserFormWriteTest
     * measures it, and pins the order by keeping the 500 as its own test.
     *
     * Every field goes through self::field() / balanceField(): a column another
     * feature adds to `users` (phone and the login ids, vip, the levels,
     * online_time, unread_count_message...) is that feature's - its guarded
     * migration and its Database/users-columns.json - and on a server without
     * it the field is neither drawn nor written. Declared anyway, an unmodified
     * repost died on SQLSTATE[42S22] Unknown column 'phone'
     * (ReportUserFormDrawsOnlyThisServersColumnsTest).
     *
     * @return Form
     */
    protected function form()
    {
        $form = new Form(new User());

        self::field($form, 'text', 'name', __('Name'));
        self::field($form, 'email', 'email', __('Email'));
        self::field($form, 'datetime', 'email_verified_at', __('Email verified at'))?->default(date('Y-m-d H:i:s'));
        self::field($form, 'password', 'password', __('Password'));
        self::field($form, 'mobile', 'phone', __('Phone'));
        self::field($form, 'text', 'google_id', __('Google id'));
        self::field($form, 'textarea', 'huawei_id', __('Huawei id'));
        self::field($form, 'text', 'facebook_id', __('Facebook id'));
        $this->balanceField($form, 'coin_balance', __('Coin balance'));
        $this->balanceField($form, 'diamond_balance', __('Coins'));
        $this->balanceField($form, 'room_coins', __('Room coins'));
        self::field($form, 'switch', 'is_leader', __('Is leader'));
        self::field($form, 'switch', 'is_sign', __('Is sign'));
        self::field($form, 'switch', 'status', __('Status'))?->default(1);
        self::field($form, 'switch', 'is_first_login', __('Is points first'));
        self::field($form, 'number', 'online_time', __('Online time'));
        self::field($form, 'display', 'dress_1', __('Dress 1'));
        self::field($form, 'display', 'dress_2', __('Dress 2'));
        self::field($form, 'display', 'dress_3', __('Dress 3'));
        self::field($form, 'display', 'dress_4', __('Dress 4'));
        self::field($form, 'text', 'mykeep', __('Mykeep'));
        self::field($form, 'text', 'system', __('System'))?->default('normal');
        self::field($form, 'text', 'channel', __('Channel'))?->default('normal');
        // users.img_1 has no other reader anywhere in the app - a plain
        // text field here lets any admin who can edit this screen write
        // arbitrary HTML/script into a column named (and everywhere else
        // treated) as an image path. image() also validates the upload the
        // way every other image column in this panel does.
        self::field($form, 'image', 'img_1', __('Img 1'));
        $this->balanceField($form, 'points', __('Points'));
        self::field($form, 'text', 'device_token', __('Device token'));
        self::field($form, 'number', 'scale', __('Scale'));
        self::field($form, 'display', 'now_room_uid', __('Now room uid'));
        self::field($form, 'textarea', 'bio', __('Bio'));
        self::field($form, 'display', 'agency_id', __('Agency id'));
        self::field($form, 'display', 'is_host', __('Is host'));
        self::field($form, 'text', 'whatsapp', __('Whatsapp'));
        $this->balanceField($form, 'old_usd', __('Old usd'));
        $this->balanceField($form, 'target_usd', __('Target usd'));
        $this->balanceField($form, 'target_token_usd', __('Target token usd'));
        self::field($form, 'text', 'uid', __('UID'));
        self::field($form, 'switch', 'is_gold_id', __('Is gold id'));
        self::field($form, 'text', 'notification_id', __('Notification id'));
        self::field($form, 'number', 'vip', __('Vip'));
        self::field($form, 'number', 'sub_sender_level', __('Sub sender level'));
        self::field($form, 'number', 'sub_receiver_level', __('Sub receiver level'));
        self::field($form, 'number', 'sub_sender_num', __('Sub sender num'));
        self::field($form, 'number', 'sub_receiver_num', __('Sub receiver num'));
        $this->balanceField($form, 'monthly_diamond_send', __('Monthly diamond send'));
        $this->balanceField($form, 'total_diamond_send', __('Total diamond send'));
        $this->balanceField($form, 'total_diamond_received', __('Total diamond received'));
        self::field($form, 'number', 'sender_level', __('Sender level'));
        self::field($form, 'number', 'received_level', __('Received level'));
        self::field($form, 'display', 'type_user', __('Type user'));
        self::field($form, 'switch', 'is_manger', __('Is manager'));
        self::field($form, 'text', 'apple_id', __('Apple id'));
        self::field($form, 'number', 'today_days', __('Today days'));
        self::field($form, 'number', 'monthly_days', __('Monthly days'));
        self::field($form, 'number', 'total_days', __('Total days'));
        self::field($form, 'text', 'lan', __('Lan'))?->default('en');
        self::field($form, 'number', 'unread_count_message', __('Unread count message'));
        self::field($form, 'number', 'country_id', __('Country id'));

        // display() draws no input, but a declared field whose column appears
        // in the request is still written by Form::prepareUpdate() - the hole
        // 8641570 found behind the read-only balances. remember_token is not
        // declared at all and is listed here for the same reason: the guard is
        // the ignore list, not the absence of an input.
        $form->ignore(self::RUNTIME_OWNED);

        $form->saved(fn (Form $form) => $this->applyBalanceAdjustments($form));

        return $form;
    }

    /** `users` has this column on this server: the base's and the agencies' always, another feature's only where it is installed */
    private static function present(string $column): bool
    {
        return UserColumns::has($column);
    }

    /** a field of a users column, declared only where the column is present (else null: no input drawn, nothing written) */
    private static function field(Form $form, string $type, string $column, string $label): ?Form\Field
    {
        return self::present($column) ? $form->{$type}($column, $label) : null;
    }

    /**
     * Show a balance, and take corrections as an amount to move rather than a
     * number to overwrite.
     *
     * An editable absolute field on a balance column is a money press. The
     * value in the input is whatever the row held when the page rendered, and
     * laravel-admin writes it back verbatim (Form::update() -> setAttribute() ->
     * save()) from a request that starts with a fresh findOrFail() outside any
     * lock. So an admin who opens this page, takes a phone call, and presses
     * save undoes every gift, redemption and reward the user earned meanwhile.
     * Measured on 2026-09-15 against the live redemption path: a real
     * /exchangeCoin pays 400 coins into `coin_balance` while the page sits open, one
     * save of that page, and the payout is gone.
     *
     * A lock would not help. There is no window to close: the stale number
     * arrives already written into the POST body, minutes old. The only shape
     * that is correct across the gap is one the database evaluates against the
     * row as it finds it, which is `column = column + delta` - the same
     * instrument ExchangeService::settle() moved to in 62ad90d, for the same
     * reason.
     *
     * The admin still corrects balances from this screen. What changes is that
     * they say "-500" instead of typing the number they believe the balance
     * should end at (the coin field takes "500": it is a deduction, and the
     * coin balances never go up from here). The current value is printed beside the box, and
     * `admin_operation_log` (config/admin.php:325) records the delta against
     * the admin who entered it - an audit trail the absolute field never
     * produced, because "set to 1000" does not say how much moved or whether
     * anything did.
     */
    private function balanceField(Form $form, string $column, string $label): void
    {
        if (! self::present($column)) {
            return;
        }

        $whole = ! in_array($column, self::FRACTIONAL_BALANCES, true);

        $form->display($column, $label);

        // #1045 P1-3 / W10: above AdminBalanceAdjustment::MAX_COINS the server asks for `confirm_amount` (checked in applyBalanceAdjustments)
        $rules = $whole ? 'nullable|integer' : 'nullable|numeric';

        $coins = $column === 'coin_balance';
        $help = match (true) {
            $coins => __('wallet::wallet.coin_deduction_help'),
            in_array($column, self::DEDUCT_ONLY_BALANCES, true), in_array($column, AdminBalanceAdjustment::NO_INCREASE_COLUMNS, true) => __('report_user_deduct_only_help'),
            default => __('Amount to add, or a negative amount to deduct. Leave empty to change nothing.'),
        };
        $form->text($column . '_adjustment', $label . ' — ' . ($coins ? __('wallet::wallet.coin_deduction') : __('adjustment')))
            ->rules($rules)
            ->help($help);

        // display() renders no input, but it is still a declared field, and
        // Form::prepareUpdate() writes any declared field whose column appears
        // in the request. Without this the absolute write comes straight back
        // for anyone who adds `coin_balance=999` to the POST by hand. The adjustment
        // field is ignored for the ordinary reason: `users` has no such column.
        $form->ignore([$column, $column . '_adjustment']);

        if ($column === 'coin_balance') {
            $form->text('coin_balance_adjustment_reason', $label . ' — ' . __('reason'))
                ->help(__('Required when the amount above is not empty. It is kept on the coin ledger and the charges row.'));
            $form->ignore(['coin_balance_adjustment_reason']);

            $form->text(AdminBalanceAdjustment::CONFIRM_FIELD, $label . ' — ' . __('confirm amount'))
                ->help(__('Only for an amount above the ceiling for one correction: type the same amount again.'));
            $form->ignore([AdminBalanceAdjustment::CONFIRM_FIELD]);
        }
    }

    /**
     * Apply the submitted adjustments as deltas the database computes.
     *
     * Read and write sit inside one transaction behind FOR UPDATE, so the
     * balance a rejection is judged against is the balance the writes land on.
     * The writes are deltas anyway, which is what keeps them correct against
     * the lock-free absolute writers of these columns catalogued in
     * ExchangeService::settle() - the lock only serialises the "would this go
     * negative" question.
     *
     * No diamond-ledger row is written here, and the omission is deliberate
     * rather than the gap bb8763f2 closed on the other screen. That row exists
     * for `exchange_diamonds`, the one column whose ledger already tracks every
     * other movement of it - and this form has never bound exchange_diamonds
     * at all. The columns it does bind are coin wallets and cumulative
     * counters with their own ledgers or none; writing UserDiamondLogType
     * rows for them would record a movement of something else.
     *
     * `coin_balance` IS logged, though (voice-room/meow-live-backend#300, guard
     * unification with UserSettingController's identical fix): it is the one
     * column here with its own general-purpose ledger every other coin
     * movement in the app already writes to (user_coin_logs, via
     * UserCoinLogHelper), and this twin form had the exact same gap - a
     * correction here left no row the user's own coin history could show,
     * only the admin's own operation log.
     *
     * Column names are spliced into SQL, so they come from the allowlist and
     * from nowhere else; the amounts are bound.
     */
    private function applyBalanceAdjustments(Form $form)
    {
        $adjustments = [];

        // an admin adds COINS only (owner 11-13): a raise of any diamond or dollar column is refused whatever this form offers (a hand-made POST
        // names any of them), through the wallet's one list, before anything is read or written (the same check as UserSettingController)
        $typed = [];
        foreach (AdminBalanceAdjustment::NO_INCREASE_COLUMNS as $column) {
            $typed[$column] = request()->input($column . '_adjustment');
        }
        if (($refusal = AdminBalanceAdjustment::refuseIncreases($typed)) !== null) {
            return $refusal;
        }

        foreach (self::ADJUSTABLE_BALANCES as $column) {
            // a column this server does not have is never spliced into the lock read (a hand-made POST names it as well as the form)
            if (! self::present($column)) {
                continue;
            }
            $submitted = request()->input($column . '_adjustment');

            // the coin field is a DEDUCTION (Wallet 1.22.8, the same reader as UserSettingController): a positive whole number N takes N;
            // zero, a negative, a fraction or any other text is a 422, never a guess of the sign and never the 500 of the ledger's refusal
            if ($column === 'coin_balance') {
                try {
                    $delta = AdminBalanceAdjustment::deductionDelta($submitted);
                } catch (\InvalidArgumentException) {
                    return response()->json(AdminBalanceAdjustment::deductionInvalidBody('coin_balance_adjustment'), 422);
                }
                if ($delta !== null) {
                    $adjustments[$column] = $delta;
                }

                continue;
            }

            if ($submitted === null || $submitted === '' || (float) $submitted == 0.0) {
                continue;
            }

            $adjustments[$column] = in_array($column, self::FRACTIONAL_BALANCES, true)
                ? (float) $submitted
                : (int) $submitted;

            if (in_array($column, self::DEDUCT_ONLY_BALANCES, true) && $adjustments[$column] > 0) {
                $field = $column . '_adjustment';

                return response()->json([
                    'code' => self::INCREASE_REFUSED_CODE,
                    'message' => __('report_user_increase_refused'),
                    'errors' => [$field => [__('report_user_increase_refused')]],
                ], 422);
            }
        }

        if ($adjustments === []) {
            return;
        }

        // #1045 P1-3/P2: EVERY balance correction has a ceiling and needs a reason (the reason is kept on the charges row of a coin correction
        // and in the admin operation log for the rest), checked here as well as in the field rules (a hand-made POST skips the form)
        $balanceReason = trim((string) request()->input('coin_balance_adjustment_reason'));
        foreach ($adjustments as $column => $delta) {
            // the coin field is typed as a positive number of coins to take, and its confirmation is that same number typed again
            if (! AdminBalanceAdjustment::amountConfirmed($column === 'coin_balance' ? -$delta : $delta, request()->input(AdminBalanceAdjustment::CONFIRM_FIELD))) {
                return response()->json(AdminBalanceAdjustment::confirmationBody(AdminBalanceAdjustment::CONFIRM_FIELD), 422);
            }
        }
        if (! AdminBalanceAdjustment::reasonIsValid($balanceReason)) {
            return back()->withInput()->withErrors(['coin_balance_adjustment_reason' => __('A reason is required for a coin correction.')]);
        }

        $userId = (int) $form->model()->getKey();
        $rejected = [];
        $overflow = [];
        $gone = false;

        DB::transaction(function () use ($adjustments, $userId, &$rejected, &$overflow, &$gone, $balanceReason) {
            $columns = implode(', ', array_map(fn ($c) => "`{$c}`", array_keys($adjustments)));
            $current = DB::selectOne("SELECT {$columns}, deleted_at FROM users WHERE id = ? FOR UPDATE", [$userId]);
            // a deleted account keeps its balances through its restore period and is given up after it: nothing is
            // added to or taken from it by hand (the same rule as UserSettingController; the form found the account
            // alive, the row lock is where its deletion is seen)
            if ($current === null || $current->deleted_at !== null) {
                $gone = true;

                return;
            }

            foreach ($adjustments as $column => $delta) {
                if ($current->$column + $delta < 0) {
                    $rejected[] = $column;
                }
                if (AdminBalanceAdjustment::exceedsColumn($column, $current->$column + $delta)) {
                    $overflow[] = $column;
                }
            }

            if ($rejected !== [] || $overflow !== []) {
                return;
            }

            foreach ($adjustments as $column => $delta) {
                DB::update(
                    "UPDATE users SET `{$column}` = `{$column}` + ?, updated_at = ? WHERE id = ? AND deleted_at IS NULL",
                    [$delta, (new User)->freshTimestampString(), $userId]
                );
            }

            if (isset($adjustments['coin_balance'])) {
                AdminBalanceAdjustment::record($userId, $adjustments['coin_balance'], $current->coin_balance, $balanceReason, (int) Admin::user()->id);
            }
        });

        if ($gone) {
            return back()->withInput()->withErrors(['coin_balance_adjustment' => __('report_user_account_deleted_no_correction')]);
        }

        if ($overflow !== []) {
            return response()->json(AdminBalanceAdjustment::columnLimitBody($overflow), 422);
        }

        if ($rejected !== []) {
            return back()->withInput()->withErrors(array_map(
                fn ($column) => __('This deduction would take :column below zero.', ['column' => $column]),
                array_combine(
                    array_map(fn ($c) => $c . '_adjustment', $rejected),
                    $rejected
                )
            ));
        }

        // The raw statements fire no model events, so the key that carries a
        // balance is cleared by hand - the same one ExchangeService clears,
        // and without which the app serves the pre-correction figure for ten
        // minutes (UserController.php:1711). (The rooms' own cache is the rooms'
        // to clear: the agencies name no other feature.)
        \Cache::forget("data_user_{$userId}");
    }
}

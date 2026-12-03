<?php

namespace Modules\Wallet\Http\Controllers\Web;

use App\Admin\Controllers\MainController;
use App\Admin\Presenters\UserPresenter;
use App\Models\User;
use App\Support\KnownRelations;
use Modules\Wallet\Support\WithdrawalSources;
use Carbon\Carbon;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Form;
use Encore\Admin\Grid;
use Encore\Admin\Layout\Content;
use Illuminate\Support\Facades\DB;
use Modules\Wallet\Entities\UserWallet;
use Modules\Wallet\Entities\UserWithdrawal;
use Modules\Wallet\Entities\WalletLog;

class UserWithdrawalController extends MainController
{
    public $permission_name = 'user-withdrawal';

    public function index(Content $content)
    {
        return parent::index($content
            ->title(__('Withdrawal Requests'))
            ->body($this->grid()));
    }

    /**
     * Finished requests only (approved/rejected) — the pending queue lives on
     * index. parent::index runs the same browse-user-withdrawal gate.
     */
    public function log(Content $content)
    {
        return parent::index($content
            ->title(__('Withdrawal Requests Log'))
            ->body($this->grid(historyOnly: true)));
    }

    public function show($id, Content $content)
    {
        return parent::show($id, $content
            ->title(__('User Withdrawal'))
            ->body($this->detail($id)));
    }

    /**
     * A withdrawal request is created ONLY by WalletHelper::createWithdrawal (which reserves the amount in the same transaction) and
     * changes state ONLY through approve() and reject(). The generic create/edit/store/update/destroy of this resource let a panel
     * account with a plain edit/create/delete slug write the amount, the user or the status of a request (or add one nothing was reserved
     * for) and then approve it: approve cut what the row said, not what had been reserved (pending_amount went negative). Closed for good.
     */
    public function create(Content $content)
    {
        $this->refuseGenericWrite();
    }

    public function edit($id, Content $content)
    {
        $this->refuseGenericWrite();
    }

    public function store()
    {
        $this->refuseGenericWrite();
    }

    public function update($id)
    {
        $this->refuseGenericWrite();
    }

    public function destroy($id)
    {
        $this->refuseGenericWrite();
    }

    private function refuseGenericWrite(): never
    {
        abort(403, __('Withdrawal requests are settled with approve or reject only.'));
    }


    protected function grid(bool $historyOnly = false)
{
    $grid = new Grid(new UserWithdrawal());
    $grid->disableCreateButton();
    $grid->disableRowSelector();
    $grid->actions(function ($actions) {
        $actions->disableEdit();
        $actions->disableDelete();
    });
    $grid->model()->with(KnownRelations::of(UserWithdrawal::class, ['bd', 'user.profile', 'agency']))->orderBy('id', 'desc');

    if ($historyOnly) {
        $grid->model()->where('status', '!=', 'pending');
    } else {
        $grid->model()->where('status', 'pending');
    }

    $grid->column('id', __('ID'))->sortable();


    $grid->column('user_id', __('User'))->display(function ($name) {
        // A BD withdrawal carries user_id = NULL by design (he is an
        // admin_users row), so the requester is named from bd_id instead.
        if ($this->bd_id) {
            // Bd carries a type=bd global scope, so this can resolve to null
            // for a row whose position was repurposed — fall back to the id.
            $bd = $this->bd;
            return e(\App\Support\Identity\AccountName::of($bd, "#{$this->bd_id}"));
        }

        $user = $this->user;
        if (! $user) {
            return __('No User');
        }

        return app(UserPresenter::class)->adminUserCard($user, withoutLevels: true);
    });
    $grid->column('agency_id', __('Source'))->display(function ($agencyId) {
        if ($this->bd_id) {
            return __('BD');
        }

        if (!$agencyId) {
            return __('Personal');
        }

        $agency = $this->agency;
        return __('Agency') . ($agency ? ': ' . $agency->name : " #{$agencyId}");
    });

    $grid->column('amount', __('Amount'))->display(function ($value) {
        return number_format($value, 2);
    });

    if ($historyOnly) {
        $grid->column('status', __('Status'))->display(function ($status) {
            return $status === 'approved'
                ? '<span class="text-success">' . __('Approved') . '</span>'
                : '<span class="text-danger">' . __('Rejected') . '</span>';
        });
    } else {
        $grid->column('status', __('Status'))->using([
            'pending' => __('Pending'),
            'approved' => __('Approved'),
            'rejected' => __('Rejected'),
        ]);
    }

    $grid->column('created_at', __('Created At'))->display(function ($value) {
        return Carbon::parse($value)->format('Y-m-d H:i');
    });


    if ($historyOnly) {
        $grid->filter(function (Grid\Filter $filter) {
            $filter->disableIdFilter();
            $filter->equal('status', __('Status'))->select([
                'approved' => __('Approved'),
                'rejected' => __('Rejected'),
            ]);
            $filter->between('created_at', __('Created At'))->date();
        });
    }

    // the row's View / approve / reject buttons are the kit's row-actions menu (approve and reject confirm, then call approve()/reject())
    $grid->disableCreateButton();
        $grid->actions(function ($actions) use ($historyOnly) {
            $actions->disableEdit();
            $actions->disableDelete();
            if (! $historyOnly) {
                $actions->add(new \Modules\Wallet\Admin\Actions\ApproveWithdrawalAction());
                $actions->add(new \Modules\Wallet\Admin\Actions\RejectWithdrawalAction());
            }
        });


        return $grid;
}

protected function detail($id)
{
    $withdrawal = UserWithdrawal::findOrFail($id);

    $show = new \Encore\Admin\Show($withdrawal);

    $show->field('id', __('ID'));

    $show->field('user_id', __('User'))->as(function ($userId) use ($withdrawal) {
        // A BD withdrawal carries user_id = NULL by design; name him from bd_id.
        if ($withdrawal->bd_id) {
            $bd = $withdrawal->bd;
            return $bd ? \App\Support\Identity\AccountName::of($bd) . " (#{$withdrawal->bd_id})" : "#{$withdrawal->bd_id}";
        }

        $user = \App\Models\User::find($userId);
        return $user ? $user->uid . '_' . $user->name : '-';
    });

    $show->field('agency_id', __('Source'))->as(function ($agencyId) use ($withdrawal) {
        if ($withdrawal->bd_id) {
            return __('BD');
        }
        if (!$agencyId) {
            return __('Personal');
        }
        $agency = $withdrawal->agency;
        return __('Agency') . ($agency ? ': ' . $agency->name : '') . " (#{$agencyId})";
    });

    $show->field('amount', __('Amount'))->as(fn($v) => number_format($v, 2));

    $show->field('status', __('Status'))->as(function ($status) {
        return match($status) {
            'pending' => __('Pending'),
            'approved' => __('Approved'),
            'rejected' => __('Rejected'),
            default => $status,
        };
    });

    // The withdraw method + field snapshot are written by
    // WalletHelper::createWithdrawal as meta.method_name(_en) and
    // meta.fields[] ({field_id,name,name_en,type,value}) — one row per
    // field the user actually filled for the method they picked at request
    // time. Reading the snapshot (not a live payment_withdraw_types lookup)
    // keeps this page accurate even if the method/field is renamed or
    // deleted afterward.
    $show->field('payment_withdraw_type_id', __('Withdrawal Method'))->unescape()->as(function () use ($withdrawal) {
        $meta = UserWithdrawalController::normalizedMeta($withdrawal->meta);
        $locale = app()->getLocale();

        $name = $locale === 'en'
            ? ($meta['method_name_en'] ?? $meta['method_name'] ?? null)
            : ($meta['method_name'] ?? $meta['method_name_en'] ?? null);

        return $name ? e($name) : '-';
    });

    $show->field('meta', __('Fields'))->unescape()->as(function () use ($withdrawal) {

        $meta = UserWithdrawalController::normalizedMeta($withdrawal->meta);
        $locale = app()->getLocale();

        $fields = $meta['fields'] ?? null;

        // Rows written before the payment_withdraw_type_id unification
        // (2026-08-10) hold no fields[] snapshot — fall back to whatever
        // raw key => value pairs the old free-form meta carried, so
        // historical requests still show something instead of a blank table.
        if (!is_array($fields) || empty($fields)) {
            $legacy = array_diff_key($meta, array_flip(['payment_withdraw_type_id', 'method_name', 'method_name_en', 'fields']));

            if (empty($legacy)) {
                return '<p>-</p>';
            }

            $html = '<table class="table table-bordered" style="width:100%;">';
            $html .= '<thead><tr><th style="width:30%">' . __('Field') . '</th><th>' . __('Value') . '</th></tr></thead><tbody>';

            foreach ($legacy as $key => $value) {
                $valueText = is_scalar($value) ? (string) $value : json_encode($value, JSON_UNESCAPED_UNICODE);
                $html .= sprintf('<tr><td><strong>%s</strong></td><td>%s</td></tr>', e($key), e($valueText));
            }

            $html .= '</tbody></table>';

            return $html;
        }

        $html = '<table class="table table-bordered" style="width:100%;">';
        $html .= '<thead><tr><th style="width:30%">' . __('Field') . '</th><th>' . __('Value') . '</th></tr></thead><tbody>';

        foreach ($fields as $field) {
            if (!is_array($field)) {
                continue;
            }

            $name = $locale === 'en'
                ? ($field['name_en'] ?? $field['name'] ?? '-')
                : ($field['name'] ?? $field['name_en'] ?? '-');

            $html .= sprintf(
                '<tr><td><strong>%s</strong></td><td>%s</td></tr>',
                e($name),
                e((string) ($field['value'] ?? ''))
            );
        }

        $html .= '</tbody></table>';

        return $html;
    });

    $show->field('created_at', __('Created At'))->as(function ($v) {
        return Carbon::parse($v)->format('Y-m-d H:i');
    });

    // Lets the admin approve/reject from this same page instead of going
    // back to the queue. Hidden once decided — approve()/reject() themselves
    // are untouched, this only renders links to the same existing endpoints.
    $show->field('review_actions', __('Actions'))->unescape()->as(function () use ($withdrawal) {
        if ($withdrawal->status !== 'pending') {
            return '';
        }

        return UserWithdrawalController::renderReviewActionsHtml($withdrawal->id);
    });

    return $show;
}

/**
 * `meta` is cast to `array` on the model, but rows can still hold a raw
 * JSON string (legacy inserts, manual DB edits) — decode defensively so
 * the show page never has to null-check twice.
 *
 * public + called by literal class name (never self:: / $this->) from the
 * Show\Field ->as() closures above: Encore rebinds those closures to the
 * MODEL via Closure::call($model, ...) (see Show\Field::render()), which
 * also rebinds `self`/private-method access to the model's class — self::
 * here would silently try to call UserWithdrawal::normalizedMeta() instead.
 */
public static function normalizedMeta($meta): array
{
    if (is_string($meta)) {
        $decoded = json_decode($meta, true);
        $meta = json_last_error() === JSON_ERROR_NONE ? $decoded : null;
    }

    return is_array($meta) ? $meta : [];
}

/**
 * The approve / reject buttons of the detail page: each opens a drawer that asks, and posts to the same two routes as the queue's row
 * actions (the form carries _from=detail, so the answer is a redirect back to the queue instead of the JSON).
 *
 * public static because it is called by literal class name from a Show\Field ->as() closure that Encore rebinds to the model.
 */
public static function renderReviewActionsHtml($id): string
{
    return view('wallet::partials.review_actions', ['id' => (int) $id])->render();
}


    /**
     * Money movers: the whole state change runs in one transaction with the
     * withdrawal row locked first, then the wallet row (same lock order as
     * WalletHelper::createWithdrawal). The status re-check under the lock is
     * what makes a double-click / second tab a clean 400 instead of a double
     * cut. Notifications fire only after commit.
     */
    public function approve($id)
    {
        return $this->answer($this->doApprove($id));
    }

    public function reject($id)
    {
        return $this->answer($this->doReject($id));
    }

    /** the detail page posts a form (_from=detail): it gets the queue back with a message; every other caller gets the JSON */
    private function answer($result)
    {
        if (request()->input('_from') !== 'detail' || ! $result instanceof \Illuminate\Http\JsonResponse) {
            return $result;
        }
        $data = $result->getData(true);
        admin_toastr($data['message'] ?? '', ($data['success'] ?? false) ? 'success' : 'error');

        return redirect(admin_url('withdrawal-requests'));
    }

    public function doApprove($id)
    {
        // Settling moves money and these routes sit behind the bare 'admin' stack only (an empty http_path permission lets any
        // account in): the slug is named here. abort() not Permission::check(), a JSON endpoint must not exit through Pjax.
        abort_unless(Admin::user() && (Admin::user()->can('edit-user-withdrawal') || Admin::user()->can('*')), 403, __('Permission denied'));

        $withdrawal = UserWithdrawal::findOrFail($id);

        if ($withdrawal->bd_id) {
            return $this->settleBdWithdrawal($id, approved: true);
        }

        if ($withdrawal->agency_id) {
            return $this->settleAgencyWithdrawal($id, approved: true);
        }

        UserWallet::firstOrCreate(['user_id' => $withdrawal->user_id]);

        $result = DB::transaction(function () use ($id) {
            $withdrawal = UserWithdrawal::where('id', $id)->lockForUpdate()->firstOrFail();

            if ($withdrawal->status !== 'pending') {
                return ['error' => 'processed'];
            }

            $wallet = UserWallet::where('user_id', $withdrawal->user_id)->lockForUpdate()->first();
            $available = wallet_available_by_wallet($wallet);

            // The amount was already reserved into pending_amount at request time,
            // so availability EXCLUDES it. Release the reservation before checking
            // coverage — requiring $available >= amount would demand double funds
            // and make a full-balance withdrawal impossible to approve.
            if ($available + $withdrawal->amount < $withdrawal->amount) {
                return ['error' => 'insufficient'];
            }

            $wallet->cut_amount += $withdrawal->amount;
            $wallet->pending_amount -= $withdrawal->amount;
            $wallet->save();

            $withdrawal->status = 'approved';
            $withdrawal->save();

            $after_amount = wallet_available_by_wallet($wallet);

            // APPEND, never rewrite the hold row: another writer (SalaryTransactionController::updateUserSalary) also writes
            // operation='withdrawal_pending' with related_id set to a USER id, so a lookup by related_id + operation could
            // overwrite another user's open hold, and rewriting a hold erases the fact that it existed.
            //
            // The hold already took the money out of available. Settling it moves
            // it from pending to cut, which leaves available untouched — hence a
            // 0.00 delta, exactly as ledgerSettleReservation records it.
            WalletLog::create([
                'wallet_id' => $wallet->id,
                'user_id' => $withdrawal->user_id,
                'amount' => 0,
                'operation' => 'payout',
                'type' => 'user',
                'before_amount' => $available,
                'after_amount' => $after_amount,
                'related_id' => $withdrawal->id,
            ]);

            return ['withdrawal' => $withdrawal];
        });

        if (isset($result['error'])) {
            return $result['error'] === 'insufficient'
                ? response()->json(['success' => false, 'message' => __('The available balance is not enough')], 400)
                : response()->json(['message' => __('This operation has already been completed')], 400);
        }

        $withdrawal = $result['withdrawal'];
        app(\Modules\Wallet\Services\WithdrawalNotifier::class)->withdrawalApproved($withdrawal->user, $withdrawal->amount);

        return response()->json([ 'success'=> true ,'message' => __('The withdrawal was approved successfully')]);
    }

    public function doReject($id)
    {
        // Settling moves money and these routes sit behind the bare 'admin' stack only (an empty http_path permission lets any
        // account in): the slug is named here. abort() not Permission::check(), a JSON endpoint must not exit through Pjax.
        abort_unless(Admin::user() && (Admin::user()->can('edit-user-withdrawal') || Admin::user()->can('*')), 403, __('Permission denied'));

        $withdrawal = UserWithdrawal::findOrFail($id);

        if ($withdrawal->bd_id) {
            return $this->settleBdWithdrawal($id, approved: false);
        }

        if ($withdrawal->agency_id) {
            return $this->settleAgencyWithdrawal($id, approved: false);
        }

        UserWallet::firstOrCreate(['user_id' => $withdrawal->user_id]);

        $result = DB::transaction(function () use ($id) {
            $withdrawal = UserWithdrawal::where('id', $id)->lockForUpdate()->firstOrFail();

            if ($withdrawal->status !== 'pending') {
                return ['error' => 'processed'];
            }

            $wallet = UserWallet::where('user_id', $withdrawal->user_id)->lockForUpdate()->first();
            $available = wallet_available_by_wallet($wallet);

            $wallet->pending_amount -= $withdrawal->amount;
            $wallet->save();

            $withdrawal->status = 'rejected';
            $withdrawal->save();

            $after_amount = wallet_available_by_wallet($wallet);

            // APPEND, never rewrite the hold row — see approve() above for the
            // cross-user overwrite this closes.
            //
            // Rewriting also invented money in the ledger: the hold row (+amount
            // under the old sign convention) was turned into an 'add' of the same
            // amount, so a refused withdrawal read as an incoming credit that
            // never happened. Live proof on a client: one row (+400.00 'add' for the
            // refused withdrawal) and another (+50.00) — 450.00 of
            // ledger money against wallets that never received a cent of it.
            //
            // Releasing the hold genuinely returns the money to available, so
            // this row is a real +amount, and it now sits BESIDE the -amount hold
            // instead of on top of it: the pair nets to zero, which is the truth.
            WalletLog::create([
                'wallet_id' => $wallet->id,
                'user_id' => $withdrawal->user_id,
                'amount' => $withdrawal->amount,
                'operation' => 'withdrawal_released',
                'type' => 'user',
                'before_amount' => $available,
                'after_amount' => $after_amount,
                'related_id' => $withdrawal->id,
            ]);

            return ['withdrawal' => $withdrawal];
        });

        if (isset($result['error'])) {
            return response()->json(['message' => __('This operation has already been completed')], 400);
        }

        $withdrawal = $result['withdrawal'];
        app(\Modules\Wallet\Services\WithdrawalNotifier::class)->withdrawalRejected($withdrawal->user, $withdrawal->amount);

        return response()->json(['success'=> true ,'message' => __('The request was rejected and the amount removed from pending')]);
    }

    /**
     * Agency-sourced withdrawal (source=agency at request time, `agency_id`
     * set): approve/reject settle the hold on that agency's OWN
     * agency_wallets row via the agency WithdrawalSource — the
     * requester's personal users_wallets row named by `user_id` is never
     * read or touched. Same lock-then-recheck-status shape as the personal
     * approve()/reject() above, so a double-click / second tab is a clean
     * "already processed" instead of a double settle.
     */
    /**
     * BD-sourced withdrawal (`bd_id` set): approve/reject settle the hold on
     * his bd_monthly_earnings rows via the BD WithdrawalSource — approved turns the hold
     * into a cut, rejected releases it. Neither the personal users_wallets row
     * nor any agency wallet is read or touched.
     *
     * Same lock-then-recheck-status shape as the personal and agency settles
     * above, and the same lock ORDER as every other BD money path: the
     * withdrawal row first, then the salary rows ascending by id (inside
     * BdEarningsLedger), so a double-click or a second tab is a clean "already
     * processed" rather than a double cut, and nothing here can deadlock
     * against a concurrent commission sale.
     *
     * No notification is sent: app(\Modules\Wallet\Services\WithdrawalNotifier::class)->withdrawalApproved/Rejected
     * are typed `User $user` and a BD is an admin_users row, so passing one
     * would be a TypeError. Notifying a BD needs those signatures widened —
     * that is a build, not a fix (the same limitation
     * tests/Feature/Regression/BdWithdrawalGatesTest records for hostSalary).
     */
    private function settleBdWithdrawal($id, bool $approved)
    {
        $source = WithdrawalSources::require('bd');

        $result = DB::transaction(function () use ($id, $approved, $source) {
            $withdrawal = UserWithdrawal::where('id', $id)->lockForUpdate()->firstOrFail();

            if ($withdrawal->status !== 'pending') {
                return ['error' => 'processed'];
            }

            $source->settle($withdrawal->bd_id, $withdrawal->amount, $approved, $withdrawal->id);

            $withdrawal->status = $approved ? 'approved' : 'rejected';
            $withdrawal->save();

            return ['withdrawal' => $withdrawal];
        });

        if (isset($result['error'])) {
            return response()->json(['message' => __('This operation has already been completed')], 400);
        }

        return $approved
            ? response()->json(['success' => true, 'message' => __('The withdrawal was approved successfully')])
            : response()->json(['success' => true, 'message' => __('The request was rejected and the amount removed from pending')]);
    }

    private function settleAgencyWithdrawal($id, bool $approved)
    {
        $source = WithdrawalSources::require('agency');

        $result = DB::transaction(function () use ($id, $approved, $source) {
            $withdrawal = UserWithdrawal::where('id', $id)->lockForUpdate()->firstOrFail();

            if ($withdrawal->status !== 'pending') {
                return ['error' => 'processed'];
            }

            $source->settle($withdrawal->agency_id, $withdrawal->amount, $approved, $withdrawal->id);

            $withdrawal->status = $approved ? 'approved' : 'rejected';
            $withdrawal->save();

            return ['withdrawal' => $withdrawal];
        });

        if (isset($result['error'])) {
            return response()->json(['message' => __('This operation has already been completed')], 400);
        }

        $withdrawal = $result['withdrawal'];

        if ($approved) {
            app(\Modules\Wallet\Services\WithdrawalNotifier::class)->withdrawalApproved($withdrawal->user, $withdrawal->amount);
            return response()->json(['success' => true, 'message' => __('The withdrawal was approved successfully')]);
        }

        app(\Modules\Wallet\Services\WithdrawalNotifier::class)->withdrawalRejected($withdrawal->user, $withdrawal->amount);
        return response()->json(['success' => true, 'message' => __('The request was rejected and the amount removed from pending')]);
    }
}

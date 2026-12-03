<?php

namespace App\Admin\Actions;

use Exception;
use App\Models\Ban;
use App\Support\BanRestrictions;
use App\Models\User;
use App\Models\Admin;
use Encore\Admin\Form;
use App\Helpers\Common;
use App\Enums\BanDuration;
use App\Support\DeviceIds;
use Illuminate\Support\Str;
use Illuminate\Http\Request;
use Encore\Admin\Actions\Action;
use Encore\Admin\Auth\Permission;
use Illuminate\Support\Facades\DB;
use App\Services\Notifications\Notifier;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Auth;
use Encore\Admin\Facades\Admin as AuthAdmin;
use App\Admin\Actions\Concerns\AnnouncesAfterCommit;

class BanUser extends Action
{
    private const FULL_BAN_TYPES = ['normal', 'device'];

    use AnnouncesAfterCommit;

    public $name;

    protected $selector = '.ban_user_action';
    public $permission_name = 'bans';

    /** Panel staff only: no portal applies a ban. */
    public function authorize($user, $model = null): bool
    {
        return $user
            && \App\Http\Middleware\AuthenticateWeb::panelOwnsType('admin', $user->type)
            && $user->can('create-' . $this->permission_name);
    }

    public function handle(Request $request)
    {
        // A preset, or "custom" with an amount of hours (1 to 365 days). null = permanent, false = not chosen.
        $hours = false;
        if ((string) $request->input('duration') === 'custom') {
            $custom = filter_var($request->input('custom_hours'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => BanDuration::CUSTOM_MAX_HOURS]]);
            $hours = $custom === false ? false : $custom;
        } elseif ($preset = BanDuration::tryFrom((string) $request->input('duration'))) {
            $hours = $preset->hours();
        }
        $durationColumn = $hours === null ? BanDuration::PERMANENT_HOURS : $hours;
        $types = array_values(array_intersect((array) $request->input('type', []), self::FULL_BAN_TYPES));
        $restrictions = array_values(array_filter(array_map(
            fn ($value) => BanRestrictions::is((string) $value) ? (string) $value : null,
            (array) $request->input('restrictions', [])
        )));

        if ($hours === false) {
            return $this->response()->error(__('Choose a ban duration'))->refresh();
        }
        if ($types === [] && $restrictions === []) {
            return $this->response()->error(__('Choose what the ban covers'))->refresh();
        }

        // the small ID, and nothing else: it never changes and never repeats. A shown number (the public number, a worn one) is a look
        // on a name; typing it here must not ban whoever else holds that digit as an ID.
        $typed = trim((string) $request->input('uid'));
        $user = ctype_digit($typed)
            ? app(\App\Contracts\AdminRecordScope::class)->constrainUsers(User::query())->where('users.id', (int) $typed)->first()
            : null;
        if (!$user) return $this->response()->error(__('user not found'))->refresh();

        $userUid = $user->uid;
        $messages = [];
        $warnings = [];
        $newFullBan = false;

        if (in_array('device', $types, true) && !DeviceIds::isReal($user->device_token)) {
            return $this->response()->error(__('This account has no device id (the app could not read it), so a device ban would block other phones or nothing. Nothing was banned. Untick device and ban the account instead.'));
        }

        // Uploaded once, before the transaction (see git history for why).
        $img = $request->file('img') ? Common::upload('bans', $request->file('img')) : "";

        $base = [
            'uid'            => $userUid,
            'user_id'        => $user->id,
            'duration'       => $durationColumn,
            'expires_at'     => $hours === null ? null : now()->addHours($hours),
            'user_type'      => 0,
            'staff_id'       => Auth::id(),
            // ONE reason, in the language the operator wrote it in: it is kept in the column of the panel's default language
            \App\Support\I18n\DefaultLanguageText::column('bans', 'description') => $request->description,
            'img'            => $img,
        ];

        // Staff-only; never shown to the user. Written only when given, so a plain ban touches no new column.
        $note = mb_substr(trim((string) $request->input('internal_note')), 0, 500);
        if ($note !== '') {
            $base['internal_note'] = $note;
        }

        // One decision, one unit of work: all rows of this ban or none.
        DB::transaction(function () use ($user, $types, $restrictions, $base, &$messages, &$newFullBan) {
            // Two operators banning the same account at once would both pass
            // the checks below (or both lift, then both create) and leave two
            // active rows; the account row makes them take turns.
            User::query()->whereKey($user->id)->lockForUpdate()->first(['id']);

            foreach ($types as $type) {
                if (Ban::ofAccountOf($user)->where('type', $type)->active()->exists()) {
                    $messages[] = $type === 'device' ? __('already have device ban') : __('already have normal ban');
                    continue;
                }

                if ($type === 'device') {
                    Ban::query()->create($base + ['type' => 'device', 'device_number' => $user->device_token]);
                } else {
                    Ban::query()->create($base + ['type' => 'normal']);
                }
                $newFullBan = true;
            }

            foreach ($restrictions as $restriction) {
                // A new ban on the same action replaces the old one, so the
                // operator's latest decision (shorter or longer) is the one in force.
                Ban::liftAllOfRestriction($user, $restriction, Auth::id());
                Ban::query()->create($base + ['type' => 'restriction', 'restriction' => $restriction]);
            }
        });

        // Drop the cached ban snapshot FIRST, so the ban is enforced before
        // anyone is told about it.
        \App\Services\BanGuard::invalidate($user);

        // what the features hold him in goes at once (each feature leaves what it holds him in and applies the ban there, and a full ban sends the
        // ban-device command); a hook answers the warnings of the steps that could not be done right now
        $warnings = array_merge($warnings, \App\Support\BanHooks::collect('panel_ban_applied', $user, [
            'restrictions' => $restrictions,
            'new_full_ban' => $newFullBan,
            'expires_at' => $base['expires_at'],
            'reason' => $request->description ?? '',
            // the old two keys, the same text: the features that read the context (and the room ban message the app shows) still ask for them
            'reason_ar' => $request->description ?? '',
            'reason_en' => $request->description ?? '',
            'duration' => $durationColumn,
        ]));

        if ($newFullBan) {
            $userId = $user->id;

            $staffName = (string) (AuthAdmin::user()?->name ?? '');
            $staffReason = (string) $request->description;

            $this->announceAfterCommit('ban', ['user_id' => $userId], function () use ($userId, $hours, $staffName, $staffReason) {
                $user = User::find($userId);

                if ($user) {
                    Notifier::send($hours === null ? 'account_banned_permanent' : 'account_banned', $user, ['hours' => $hours]);
                    // the other staff see who was banned, by whom, and why (off by default: the operations log already holds it)
                    Notifier::send('admin_ban_applied', 'admins', ['name' => (string) $user->name, 'admin' => $staffName, 'reason' => $staffReason]);
                }
            });
        }

        if ($restrictions !== []) {
            $userId = $user->id;
            $until = $base['expires_at']?->toDateTimeString();
            $reason = $request->description;
            $names = $restrictions;

            $this->announceAfterCommit('restriction ban', ['user_id' => $userId], function () use ($userId, $names, $until, $reason) {
                $user = User::find($userId);

                if ($user) {
                    foreach ($names as $name) {
                        Notifier::send($until === null ? 'restriction_applied_permanent' : 'restriction_applied', $user, [
                            'what' => Notifier::restrictionName($name), 'until' => $until, 'reason' => (string) $reason,
                        ]);
                    }
                }
            });
        }

        app(\App\Domain\Services\BanEnforcer::class)->afterBan($user->fresh(), $newFullBan ? $types : [], $restrictions);

        if (count($messages) > 0 && ($newFullBan || $restrictions !== [])) {
            return $this->response()->warning(implode("<br>", array_merge([__('The rest of the ban was applied.')], $messages, $warnings)))->refresh();
        }
        if (count($messages) > 0) {
            return $this->response()->error(implode("<br>", array_merge($messages, $warnings)))->refresh();
        }
        if (count($warnings) > 0) {
            return $this->response()->warning(implode("<br>", $warnings))->refresh();
        }
        return $this->response()->success('success')->refresh();
    }

    public function form()
    {
        $this->text('uid', __('ID'))->rules(['required', 'regex:/^\d+$/']);
        $this->select('duration', __('duration'))->options([
            BanDuration::ONE_HOUR->value   => __('1 hour'),
            BanDuration::SIX_HOURS->value  => __('6 hours'),
            BanDuration::ONE_DAY->value    => __('1 day'),
            BanDuration::THREE_DAYS->value => __('3 days'),
            BanDuration::ONE_WEEK->value   => __('1 week'),
            BanDuration::ONE_MONTH->value  => __('1 month'),
            BanDuration::PERMANENT->value  => __('Permanent'),
        ])->rules('required');
        $this->text('description', __('Ban reason'))
            ->rules(['required', 'string', 'max:255']);

        $this->image('img', __('img'))
            ->rules(['nullable', 'image', 'mimes:jpeg,png,jpg', 'max:5120'])
            ->setValidationMessages('img', [
                'image' => __('admin.custom_img_image'),
                'mimes' => __('admin.custom_img_mimes'),
                'max' => __('The file is larger than 5MB'),
            ]);

        $this->checkbox('type', __('Full ban'))->options([
            'normal' => __('normal'),
            'device' => __('device'),
        ]);

        // a custom ban is whatever the installed features can forbid: a base alone has none, so it offers none
        if (BanRestrictions::keys() !== []) {
            $this->checkbox('restrictions', __('Custom ban'))->options(BanRestrictions::labels());
        }
    }

    public function html()
    {
        $banText = __('create bans'); // Laravel translation
        return <<<HTML
    <a href="javascript:void(0);" class="ban_user_action pnl-btn pnl-btn--primary pnl-btn--sm">
        {$banText}
    </a>
    HTML;
    }
}

<?php

namespace Modules\Invitation\Admin\Controllers;

use App\Models\Config;
use Encore\Admin\Form;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Layout\Content;
use Encore\Admin\Controllers\AdminController;
use Encore\Admin\Auth\Permission;
use App\Helpers\Common;
use Illuminate\Http\Request;
use App\Support\I18n\ContentKeys;
use App\Support\I18n\DefaultLanguageText;
use Modules\Invitation\Entities\InvitationRules;
use Modules\Invitation\Support\InvitationEarningHelper;


class InvitationSettingsController extends AdminController
{
    public function index(Content $content)
    {
        if (!Admin::user()->can('*')) {
            Permission::check('browse-' . 'invitation-code-setting');
        }

        $content = $content->title(trans('Invitation Code Settings'));

        // the kill switch for every invitation (setting stop_invite_code): shown to platform admins only, who alone can flip it
        if (Admin::user()->can('*')) {
            $content = $content->row(view('invitation::admin.stop_switch', ['stop' => Common::stopSwitch('stop_invite_code')]));
        }

        $content = $content->body($this->form());


        return $content;
    }

    /** The kill switch for every invitation (setting stop_invite_code): platform admins only. It was UserController::request_invite_code. */
    public function closeInvitations(Request $request)
    {
        if (! Admin::user()->can('*')) {
            abort(403);
        }

        $value = $request->stop_invite_code == 'true' ? '1' : '0';

        Common::withGuardedKeyWrite(fn () => settings()->set('stop_invite_code', $value));

        return true;
    }

    public function store()
    {
        if (!Admin::user()->can('*')) {
            Permission::check('edit-' . 'invitation-code-setting');
        }

        return $this->form()->store();
    }

    protected function form()
    {
        $form = new Form(new Config());
        $form->setAction(admin_url('invitation-code/settings'));

        // Invitation Tab
        $form->tab(__('percentage invitation code'), function (Form $form) {
            $form->decimal('value', __('invitation::invitation.referrer_commission_percentage'))
                ->default($this->getValue('earn_from_invitation'))
                ->rules('required|numeric|decimal:0,2|min:0|max:100')
                ->help(__('invitation::invitation.referrer_commission_percentage_help'));

            $form->hidden('name')->default('earn_from_invitation');

            // Whole numbers: the limit is coins, and every coin store (balance, ledger, company wallet) holds whole coins and
            // rounds a fraction its own way; the days are cast to an integer by the code, so half a day would read as no expiry at all.
            $form->number('invitation_code_date', __('invitation::invitation.commission_duration_days'))
                ->default($this->getWhole('invitation_code_date', 0))
                ->rules('required|integer|min:0|max:36500')
                ->help(__('invitation::invitation.commission_duration_days_help'));

            $form->number('invitation_withdrawal_limit', __('invitation::invitation.withdrawal_limit'))
                ->default($this->getWhole('invitation_withdrawal_limit', 50000))
                ->rules('required|integer|min:0|max:' . InvitationEarningHelper::MAX_SETTING)
                ->help(__('invitation::invitation.withdrawal_limit_help'));
        });

        // General Tab — نص صفحة شروط الدعوة الذي يظهر داخل شاشة الدعوة في التطبيق
        $form->tab(__('invitation code setting'), function (Form $form) {


            // ONE box, the panel's default language; the other languages are translated on the translation page
            $rules = InvitationRules::query()->orderBy('id')->first();
            $form->textarea('content', __('invitation::invitation.rules_text'))
                ->default((string) $rules?->content)
                ->rules(DefaultLanguageText::rules(DefaultLanguageText::code(), ['string', 'max:65000']))
                ->help(__('invitation::invitation.rules_text_help') . ' ' . $this->translateLink($rules));
        });

        $form->saving(function (Form $form) {
            Config::updateOrCreate(['name' => 'earn_from_invitation'], ['value' => $form->value]);
            Config::updateOrCreate(['name' => 'invitation_code_date'], ['value' => $form->invitation_code_date]);
            Config::updateOrCreate(['name' => 'invitation_withdrawal_limit'], ['value' => $form->invitation_withdrawal_limit]);

            $row = InvitationRules::current();
            $row->content = trim((string) $form->content);
            $row->save();


            admin_toastr(__('invitation::invitation.saved_successfully'), 'success');
            return back();
        });

        return $form;
    }


    /** the link to the other languages of the rules text: its row once there is one, the table's texts before */
    private function translateLink(?InvitationRules $rules): string
    {
        $q = $rules === null ? 'content.f_invite_code__rules.' : ContentKeys::keyText('f_invite_code__rules', $rules->id, 'content');

        return '<a href="' . e(admin_url('translations?' . http_build_query(['scope' => 'content', 'q' => $q]))) . '">' . e(__('invitation::invitation.rules_translate_link')) . '</a>';
    }

    private function getValue(string $key, $default = 0)
    {
        return Config::where('name', $key)->value('value') ?? $default;
    }

    /** The whole number the code works with: a fraction an older form stored shows as what is really paid, so saving the page untouched is valid. */
    private function getWhole(string $key, $default = 0): int
    {
        return InvitationEarningHelper::wholeCoins($this->getValue($key, $default));
    }





    /** the old address of the settings page: its own form wrote to the wrong store, so it only forwards now */
    public function inviteCode()
    {
        if (!Admin::user()->can('*')) {
            Permission::check('browse-' . 'invitation-code-setting');
        }

        return redirect(admin_url('invitation-code/settings'), 301);
    }
}

<?php

namespace App\Admin\Controllers;

use App\Admin\Grid\KitCell;
use App\Models\NotificationTemplate;
use App\Services\Notifications\EmailLayout;
use App\Services\Notifications\NotificationTemplates;
use App\Services\Notifications\TemplateFeatureGroups;
use Encore\Admin\Form;
use Encore\Admin\Grid;
use Encore\Admin\Layout\Content;
use Encore\Admin\Facades\Admin;
use Illuminate\Http\Request;
use Illuminate\Support\MessageBag;

/**
 * Notifications > Notification Templates: the READY catalogue of what the app sends, not a screen to build templates.
 * Split first by feature (the base, then each installed feature that planted notifications), then by audience: what a user gets in the app,
 * and what the staff gets in the bell. A row cannot be created or deleted here
 * (the base and the installed features plant them). Its switches (enabled, in the app, email) are in the list and save by themselves, one request
 * each (switchChannel); the edit page is the text only: the in-app title and message, and for an event that can be emailed a second tab with the
 * email's subject, header, logo and message and a live preview (emailPreview). ONE box per field: the other languages come from the translation system.
 */
class NotificationsTemplatesController extends MainController
{
    public $permission_name = 'notification';

    protected $title = 'Notification Templates';

    public function index(Content $content)
    {
        // an install that migrated but was not seeded gets the catalogue's rows the first time the screen opens (insert-if-missing)
        \App\Services\Notifications\NotificationTemplates::plantBase();

        $groups = TemplateFeatureGroups::all();
        $feature = TemplateFeatureGroups::resolve(request('feature'), $groups);

        return parent::index($content
            ->title(__('Notification Templates'))
            ->body(view('admin.notifications.template-tabs', [
                'groups' => $groups,
                'feature' => $feature,
                'tab' => $this->audience() === NotificationTemplate::AUDIENCE_ADMIN ? 'panel' : 'app',
                'counts' => TemplateFeatureGroups::audienceCounts($feature),
                'base' => url()->current(),
            ]))
            ->body($this->grid()));
    }

    public function edit($id, Content $content)
    {
        return parent::edit($id, $content
            ->title(__('Edit Template'))
            ->body($this->form()->edit($id)));
    }

    public function create(Content $content)
    {
        abort(404);
    }

    public function store()
    {
        abort(404);
    }

    public function destroy($id)
    {
        abort(403);
    }

    protected function audience(): string
    {
        return request('tab') === 'panel' ? NotificationTemplate::AUDIENCE_ADMIN : NotificationTemplate::AUDIENCE_USER;
    }

    protected function grid()
    {
        $feature = TemplateFeatureGroups::resolve(request('feature'), TemplateFeatureGroups::all());
        $grid = new Grid(new NotificationTemplate());
        $grid->model()->where('audience', $this->audience())->orderBy('sort')->orderBy('id');
        $feature === TemplateFeatureGroups::BASE ? $grid->model()->whereNull('feature_slug') : $grid->model()->where('feature_slug', $feature);

        // the technical key is a small line under the title (the list is filtered by feature and tab, not by key)
        $grid->column('title', __('Notification Title'))->display(fn ($title) => e(\App\Support\I18n\Translated::of($this, 'title') ?: $title) . '<div class="pnl-hint">' . KitCell::code((string) $this->key) . '</div>');
        $canEdit = $this->canEdit();
        $switch = fn (NotificationTemplate $row, string $which, bool $on, string $label, bool $locked = false, ?string $hint = null) => $canEdit
            ? KitCell::toggle($on, admin_url('notification-templates/' . $row->id . '/switch/' . $which), $label, 'enable', 'PUT', $locked, $hint)
            : KitCell::yesNo($on);
        if ($this->audience() === NotificationTemplate::AUDIENCE_USER) {
            // a user event has two switches in the list; an event that is a dialog is shown as text, it has no switch and no email
            $grid->column('channel_in_app', __('notification_channel.in_app'))->display(fn () => $this->hasSwitches()
                ? $switch($this, 'in_app', (bool) $this->channel_in_app, __('notification_channel.in_app'), (bool) $this->mandatory, $this->mandatory ? __('Mandatory: it cannot be switched off') : null) : '');
            $grid->column('channel_email', __('notification_channel.email'))->display(fn () => $this->hasSwitches()
                ? $switch($this, 'email', (bool) $this->channel_email, __('notification_channel.email')) : '');
            $grid->column('channels', __('Channels'))->display(fn () => $this->hasSwitches() ? '' : KitCell::badges(NotificationsTemplatesController::channelNameList($this->channelList())));
        } else {
            $grid->column('channels', __('Channels'))->display(fn () => KitCell::badges(NotificationsTemplatesController::channelNameList($this->channelList())));
        }
        $grid->column('mandatory', __('Mandatory'))->help(__('Mandatory: it cannot be switched off'))
            ->display(fn ($mandatory) => $mandatory ? '<span title="' . e(__('Mandatory: it cannot be switched off')) . '">' . KitCell::badge(__('Mandatory'), 'warning') . '</span>' : '');
        $grid->column('enabled', __('Enabled'))->display(fn ($enabled) => $switch($this, 'enabled', (bool) $enabled, __('Enabled'), (bool) $this->mandatory, $this->mandatory ? __('Mandatory: it cannot be switched off') : null));

        $grid->disableCreateButton();
        $grid->disableExport();
        $grid->disableBatchActions();
        $grid->disableFilter();
        $grid->disablePagination();
        $grid->actions(function ($actions) {
            $actions->disableDelete();
            $actions->disableView();
        });

        return $grid;
    }

    protected function form()
    {
        $form = new Form(new NotificationTemplate());
        $form->setView('admin.notification_template_form');
        $this->disableFormTools($form);
        $form->tools(fn (Form\Tools $tools) => $tools->disableDelete()->disableView());

        $form->display('key', __('Key'))->with(fn ($key) => '<bdi dir="ltr">' . e((string) $key) . '</bdi>');
        $current = $this->currentRow();
        if ($current !== null && ! $current->hasSwitches()) {
            $form->display('channels', __('Channels'))->with(fn () => NotificationsTemplatesController::channelNames($current->channelList()));
        }

        $form->text('title', __('Notification Title'))->rules('required|max:120');
        $form->textarea('body', __('Message'))->rows(3)->rules('required|max:500');
        if ($current !== null && $current->hasEmailText()) {
            $form->text('email_subject', __('Email subject'))->rules('required|max:190');
            $form->text('email_header', __('Email header'))->rules('nullable|max:190')->help(__('The big title at the top of the email. Leave it empty for none.'));
            $form->image('email_logo', __('Email logo'))->move('notification-email-logos')->rules('nullable|image|mimes:png,jpg,jpeg,webp|max:1024')
                ->help(__('Leave it empty to use the app logo from the settings.'));
            $form->textarea('email_body', __('Email message'))->rows(8)->rules('required|max:5000');
        }
        $form->saving(function (Form $form) {
            $row = $form->model();
            if (! $row->exists) {
                abort(404);
            }
            if (! $row->editable) {
                // the staff's own texts are fixed: only their switch moves
                $form->ignore(['title', 'body']);
            } else {
                $errors = [];
                foreach (['title', 'body', 'email_subject', 'email_header', 'email_body'] as $field) {
                    $unknown = NotificationTemplates::unknownVariables((string) request()->input($field), $row->variableList());
                    if ($unknown !== []) {
                        $errors[$field] = [__('These variables are not available for this notification: :names', ['names' => '{' . implode('}, {', array_unique($unknown)) . '}'])];
                    }
                }
                if ($errors !== []) {
                    return back()->withInput()->withErrors(new MessageBag($errors));
                }
            }
        });
        $form->saved(function (Form $form) {
            admin_toastr(__('Success'));
        });

        return $form;
    }

    /**
     * The switch of the list: one request per switch (`which` = enabled | in_app | email, `enable` = 1|0), answered as {status, message} for the
     * kit's data-ajax-toggle. A mandatory event cannot be switched off or lose its in-app channel, and an event without switches (a dialog, a
     * staff event) has no channel to turn on.
     */
    public function switchChannel(Request $request, $id, string $which)
    {
        $this->denyUnlessCanEdit();
        $row = NotificationTemplate::query()->findOrFail($id);
        $on = $request->boolean('enable');

        if ($which === 'enabled') {
            if ($row->mandatory) {
                return $this->refuse(__('A mandatory notification cannot be switched off'));
            }
            $row->enabled = $on;
        } elseif (in_array($which, ['in_app', 'email'], true) && $row->hasSwitches()) {
            if ($which === 'in_app' && ! $on && $row->mandatory) {
                return $this->refuse(__('A mandatory notification always reaches the inbox'));
            }
            $row->channels = $row->channelsWith($which === 'in_app' ? $on : (bool) $row->channel_in_app, $which === 'email' ? $on : (bool) $row->channel_email);
        } else {
            return $this->refuse(__('This notification has no such switch'));
        }
        $row->save();

        return response()->json(['status' => true, 'message' => __('Success')]);
    }

    /** The live preview of the email tab: the subject and the HTML the email will have, with a sample for every variable. Nothing is saved. */
    public function emailPreview(Request $request, $id)
    {
        $this->denyUnlessCanEdit();
        $row = NotificationTemplate::query()->findOrFail($id);
        abort_unless($row->hasEmailText(), 404);

        $variables = $row->variableList();
        $samples = NotificationTemplates::sampleValues($variables);
        $fill = fn (string $field) => NotificationTemplates::fill(mb_substr((string) $request->input($field), 0, 5000), $variables, $samples);
        $app = $samples['app'] ?? \App\Helpers\CustomNotification::appNameOrBrand();
        $logo = \App\Services\Notifications\Notifier::emailLogoUrl(['row' => $row]);

        return response()->json([
            'subject' => $fill('email_subject'),
            'html' => EmailLayout::html($fill('email_header'), $fill('email_body'), $app, $logo, app()->getLocale()),
        ]);
    }

    private function refuse(string $message)
    {
        return response()->json(['status' => false, 'message' => $message], 422);
    }

    private function denyUnlessCanEdit(): void
    {
        abort_unless($this->canEdit(), 403, trans('admin.deny'));
    }

    private function canEdit(): bool
    {
        $user = Admin::user();

        return $user !== null && ($user->can('edit-' . $this->permission_name) || $user->can('*'));
    }

    /** @param list<string> $channels */
    public static function channelNames(array $channels): string
    {
        return implode(', ', self::channelNameList($channels));
    }

    /** @param list<string> $channels @return list<string> */
    public static function channelNameList(array $channels): array
    {
        return array_map(fn ($c) => __('notification_channel.' . ($c === 'push' ? 'panel_push' : $c)), $channels);
    }

    private function currentRow(): ?NotificationTemplate
    {
        $id = request()->route('notification_template') ?? request()->route('id');

        return $id ? NotificationTemplate::query()->find($id) : null;
    }

}

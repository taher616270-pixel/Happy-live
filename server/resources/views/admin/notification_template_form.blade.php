{{-- The page that edits a notification template (admin/notification-templates/{id}/edit). The switches (enabled, in the app, email) are NOT here: they are in
     the list and save by themselves. Two tabs: what the app shows (title + message, with a phone preview beside it) and, for an event that can be
     emailed, the email (subject, header, logo, message, and a live preview of the email under them). The variables of the event are chips above the
     fields of each tab. The fields are the laravel-admin form's own, so the controller decides which ones exist. --}}
@php
    $fields = collect($layout->columns())->flatMap(fn ($column) => $column->fields())->keyBy(fn ($field) => $field->column());
    $row = \App\Models\NotificationTemplate::query()->findOrFail($form->getResourceId());
    $hasEmail = $row->hasEmailText();
    $meaning = [];
    foreach ($row->variableList() as $variable) {
        $key = 'notification_variable.' . $variable;
        $meaning[$variable] = __($key) !== $key ? __($key) : null;
    }
    $render = fn (array $names) => collect($names)->map(fn ($name) => isset($fields[$name]) ? $fields[$name]->render() : '')->implode('');
@endphp
<div class="pnl-formpage" id="notification-template-edit">
    {!! $form->open() !!}
        @csrf
        <x-panel.error-summary :items="\App\Admin\Form\KitField::summary($errors ?? null)" />
        @if ($hasEmail)
            <x-panel.tabs :label="__('The notification')">
                <x-panel.tab pane="nt-inapp" :active="true" icon="fa fa-mobile">{{ __('notification_channel.in_app') }}</x-panel.tab>
                <x-panel.tab pane="nt-email" icon="fa fa-envelope-o">{{ __('notification_channel.email') }}</x-panel.tab>
            </x-panel.tabs>
        @endif
        <div id="nt-inapp" role="tabpanel" data-var-scope>
            <x-panel.compose>
                <x-panel.card :title="__('The notification')" :subtitle="__('What the app sends when this happens')" icon="fa fa-bell">
                    <x-panel.variable-chips :variables="$meaning" />
                    <div class="fields-group pnl-form">{!! $render(['key', 'channels', 'title', 'body']) !!}</div>
                </x-panel.card>
                <x-slot:aside>
                    <x-panel.notification-preview :live="true" :sources="['title' => 'title', 'body' => 'body']" />
                </x-slot:aside>
            </x-panel.compose>
        </div>
        @if ($hasEmail)
            <div id="nt-email" role="tabpanel" data-var-scope hidden>
                <x-panel.card :title="__('The email')" :subtitle="__('What the email of this notification says')" icon="fa fa-envelope-o">
                    <x-panel.variable-chips :variables="$meaning" />
                    <div class="fields-group pnl-form">{!! $render(['email_subject', 'email_header', 'email_logo', 'email_body']) !!}</div>
                </x-panel.card>
                <x-panel.email-preview :url="admin_url('notification-templates/' . $row->id . '/email-preview')" :fields="['email_subject', 'email_header', 'email_body']" logo-field="email_logo" />
            </div>
        @endif
        <x-panel.save-bar :cancel="admin_url('notification-templates')" :more="false" />
        @foreach ($form->getHiddenFields() as $field)
            {!! $field->render() !!}
        @endforeach
    {!! $form->close() !!}
</div>

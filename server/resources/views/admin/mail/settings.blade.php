{{-- Settings > Third Party > Email Settings (kit, item 6): one form card - the OTP confirmation of a new email account, then the
     whole mail server of the account emails (driver, host, port, encryption, username, password, from address and name) - closed by its save
     bar, then the test email. The platform administrator alone changes the mail server (MailSettingsController): whoever rewrites it decides
     where every sign-up and reset code goes. The password box is never filled; empty keeps the stored one. --}}
@php
    $mail = app(\App\Services\Mail\AccountMailSettings::class)->show();
    $mailer = app(\App\Services\Mail\RuntimeMailer::class);
    $emailConfirm = \App\Http\Controllers\Api\V1\EmailAuthController::verificationRequired();
    $canEdit = \Encore\Admin\Facades\Admin::user()?->isAdministrator() ?? false;
    $value = fn (string $key) => old($key, $mail[$key] ?? '');
@endphp
@if (! $canEdit)
    <x-panel.card :title="__('Email Settings')" icon="fa fa-envelope">
        <x-panel.alert tone="info">{{ __('Only the platform administrator can change the mail server: it decides where every sign-up and password-reset code is delivered.') }}</x-panel.alert>
    </x-panel.card>
@else
<form action="{{ admin_url('mail-settings/save') }}" method="POST" autocomplete="off">
    @csrf
    <x-panel.form-section :title="__('Email Settings')" icon="fa fa-envelope" :description="__('The mail server that sends the account emails: the sign-up code and the password-reset code.')">
        <x-panel.field :label="__('Confirm the email with an OTP code sent to it on sign-up')" for="email_register_verification" span :hint="__('email_otp_confirm_hint')">
            <div class="pnl-selectwrap"><select id="email_register_verification" name="email_register_verification" class="pnl-select">
                <option value="0" @selected(! $emailConfirm)>{{ __('No') }}</option>
                <option value="1" @selected($emailConfirm)>{{ __('Yes') }}</option>
            </select></div>
        </x-panel.field>
        @if ($mailer->deliverable())
            <x-panel.alert tone="success" class="span-2">{{ __('The mail server is set up.') }}</x-panel.alert>
        @elseif ($mailer->configured())
            <x-panel.alert tone="warning" class="span-2">{{ __('The log-only driver sends nothing: the OTP confirmation and the password-reset codes cannot reach anyone. Choose SMTP, Save, then send a test email.') }}</x-panel.alert>
        @else
            <x-panel.alert tone="warning" class="span-2">{{ __('The mail server is not set up yet: fill in the host and the from address, then Save.') }}</x-panel.alert>
        @endif
        @if ($emailConfirm && ! $mailer->deliverable())
            <x-panel.alert tone="danger" class="span-2">{{ __('The OTP confirmation is on but the mail server cannot send: new accounts and password resets are refused until you fix the server or turn the confirmation off.') }}</x-panel.alert>
        @endif
        <x-panel.alert tone="info" class="span-2">{{ __('Turning the OTP confirmation on (or changing the server while it is on) sends a real test email to your own account first; if it fails, nothing is saved.') }}</x-panel.alert>
        <div class="pnl-formdivider span-2"><span>{{ __('Mail server') }}</span></div>
        <x-panel.field :label="__('Mail driver')" for="mail_driver" :hint="__('SMTP sends the emails; Log only writes them to the server log and sends nothing (a test install).')">
            <div class="pnl-selectwrap"><select id="mail_driver" name="mail_driver" class="pnl-select">
                <option value="smtp" @selected($value('mail_driver') !== 'log')>SMTP</option>
                <option value="log" @selected($value('mail_driver') === 'log')>{{ __('Log only (nothing is sent)') }}</option>
            </select></div>
        </x-panel.field>
        <x-panel.field :label="__('SMTP host')" for="smtp_host">
            <input type="text" id="smtp_host" name="smtp_host" value="{{ $value('smtp_host') }}" class="pnl-input" dir="ltr" placeholder="smtp.example.com" spellcheck="false">
        </x-panel.field>
        <x-panel.field :label="__('SMTP port')" for="smtp_port" :hint="__('587 with TLS, 465 with SSL.')">
            <input type="number" id="smtp_port" name="smtp_port" min="1" max="65535" value="{{ $value('smtp_port') }}" class="pnl-input" dir="ltr" placeholder="587">
        </x-panel.field>
        <x-panel.field :label="__('Encryption')" for="smtp_encryption">
            <div class="pnl-selectwrap"><select id="smtp_encryption" name="smtp_encryption" class="pnl-select">
                @foreach (['tls' => 'TLS', 'ssl' => 'SSL', 'none' => __('None')] as $enc => $encLabel)
                    <option value="{{ $enc }}" @selected(($value('smtp_encryption') ?: 'tls') === $enc)>{{ $encLabel }}</option>
                @endforeach
            </select></div>
        </x-panel.field>
        <x-panel.field :label="__('SMTP username')" for="smtp_username">
            <input type="text" id="smtp_username" name="smtp_username" value="{{ $value('smtp_username') }}" class="pnl-input" dir="ltr" autocomplete="off" spellcheck="false">
        </x-panel.field>
        <x-panel.field :label="__('SMTP password')" for="smtp_password" :hint="($mail['smtp_password_enc'] ?? '') === 'set' ? __('A password is stored. Leave blank to keep it.') : __('No password stored yet.')">
            <input type="password" id="smtp_password" name="smtp_password" value="" class="pnl-input" dir="ltr" autocomplete="new-password">
        </x-panel.field>
        <x-panel.field :label="__('From address')" for="mail_from_address" :hint="__('The address the account emails come from.')">
            <input type="email" id="mail_from_address" name="mail_from_address" value="{{ $value('mail_from_address') }}" class="pnl-input" dir="ltr" placeholder="no-reply@example.com">
        </x-panel.field>
        <x-panel.field :label="__('From name')" for="mail_from_name">
            <input type="text" id="mail_from_name" name="mail_from_name" value="{{ $value('mail_from_name') }}" class="pnl-input">
        </x-panel.field>
    </x-panel.form-section>
    <x-panel.save-bar attached :more="false" />
</form>
<form action="{{ admin_url('mail-settings/test') }}" method="POST">
    @csrf
    <x-panel.form-section :title="__('Send a test email')" icon="fa fa-paper-plane" :description="__('Sends one short email through the saved mail server.')">
        <x-panel.field :label="__('Send it to')" for="test_to">
            <input type="email" id="test_to" name="test_to" value="{{ old('test_to', \Encore\Admin\Facades\Admin::user()?->email ?? '') }}" class="pnl-input" dir="ltr" required>
        </x-panel.field>
        <div class="pnl-actions pnl-formactions span-2"><button type="submit" class="pnl-btn pnl-btn--secondary"><i class="fa fa-paper-plane" aria-hidden="true"></i><span>{{ __('Send test email') }}</span></button></div>
    </x-panel.form-section>
</form>
@endif

<div>

    <x-panel.switch-item id="stopInviteCode" :label="__('invitation::invitation.stop_for_all')" :checked="$stop" />

    <script>
        @include('invitation::partials.switch-post', ['switchId' => 'stopInviteCode', 'switchUrl' => '/admin/send-request-invite-code', 'switchKey' => 'stop_invite_code'])
    </script>
</div>

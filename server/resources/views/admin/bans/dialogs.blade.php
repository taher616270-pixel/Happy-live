{{-- The bans list's two dialogs (panel kit): the full text of a ban's reason, and the lift form (an optional reason). A row opens them with
     data-ban-text / data-ban-lift; both are delegated, so a pjax reload of the rows keeps working. --}}
<x-panel.modal id="ban-text" :title="__('Full Description')" size="sm">
    <p id="ban-text-body"></p>
</x-panel.modal>

<x-panel.modal id="ban-lift" :title="__('Lift ban')" size="sm">
    <p>{{ __('Lift this ban? The user will be notified.') }}</p>
    <x-panel.field :label="__('Reason for lifting (optional)')" for="ban-lift-reason">
        <textarea class="pnl-textarea" id="ban-lift-reason" maxlength="255"></textarea>
    </x-panel.field>
    <x-slot:foot>
        <x-panel.button variant="ghost" data-modal-close>{{ __('Cancel') }}</x-panel.button>
        <x-panel.button variant="danger" id="ban-lift-confirm" icon="fa fa-unlock">{{ __('Lift ban') }}</x-panel.button>
    </x-slot:foot>
</x-panel.modal>

<script>
    (function () {
        if (window.__banDialogs) return;
        window.__banDialogs = true;
        @php
        $banT = ['lifted' => __('Ban lifted'), 'failed' => __('Could not lift the ban'), 'error' => __('Error while lifting the ban')];
        @endphp
        var T = {!! \Illuminate\Support\Js::from($banT) !!};
        var LIFT_URL = {!! \Illuminate\Support\Js::from($liftUrl) !!};
        var target = null;

        document.addEventListener('click', function (e) {
            var text = e.target.closest('[data-ban-text]');
            if (text) {
                e.preventDefault();
                document.getElementById('ban-text-body').textContent = text.getAttribute('data-ban-text');
                window.adminModal.open('ban-text');
                return;
            }
            var lift = e.target.closest('[data-ban-lift]');
            if (lift) {
                target = { user_id: lift.getAttribute('data-user-id'), uid: lift.getAttribute('data-uid'), type: lift.getAttribute('data-type'), restriction: lift.getAttribute('data-restriction') };
                document.getElementById('ban-lift-reason').value = '';
                window.adminModal.open('ban-lift');
                return;
            }
            if (e.target.closest('#ban-lift-confirm') && target) {
                $.ajax({
                    method: 'POST',
                    url: LIFT_URL,
                    data: { _token: LA.token, user_id: target.user_id, uid: target.uid, type: target.type, restriction: target.restriction, reason: document.getElementById('ban-lift-reason').value },
                    success: function (response) {
                        window.adminModal.close('ban-lift');
                        if (response.status === true) {
                            toastr.success(T.lifted);
                            $.pjax.reload('#pjax-container');
                        } else {
                            toastr.error(response.message || T.failed);
                        }
                    },
                    error: function () { toastr.error(T.error); }
                });
            }
        });
    })();
</script>

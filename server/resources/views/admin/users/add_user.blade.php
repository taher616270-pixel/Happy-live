{{-- The users list's "Add user" dialog (panel kit; its button is the table's create action, KitCreate): the administrator gives an email, a password and a name; the server checks them
     the way a sign-up by email does and answers the errors per field. --}}
<x-panel.modal id="add-user-modal" :title="__('Add user')" size="sm">
    <form id="user-add-form" class="pnl-form" autocomplete="off" novalidate>
        <x-panel.field :label="__('Email')" for="add-user-email" :required="true">
            <input class="pnl-input" id="add-user-email" name="email" type="email" maxlength="255" autocomplete="off" dir="ltr" required>
        </x-panel.field>
        <x-panel.field :label="__('Password')" for="add-user-password" :required="true" :hint="__('At least 8 characters')">
            <input class="pnl-input" id="add-user-password" name="password" type="password" minlength="8" maxlength="255" autocomplete="new-password" dir="ltr" required>
        </x-panel.field>
        <x-panel.field :label="__('Name')" for="add-user-name">
            <input class="pnl-input" id="add-user-name" name="name" type="text" maxlength="100" autocomplete="off">
        </x-panel.field>
    </form>
    <x-slot:foot>
        <x-panel.button variant="ghost" data-modal-close>{{ __('Cancel') }}</x-panel.button>
        <x-panel.button variant="primary" id="user-add-save" icon="fa fa-check">{{ __('Add user') }}</x-panel.button>
    </x-slot:foot>
</x-panel.modal>

<script>
    (function () {
        if (window.__addUserDialog) return;
        window.__addUserDialog = true;
        var URL = {!! \Illuminate\Support\Js::from($addUrl) !!};
        var FAIL = {!! \Illuminate\Support\Js::from(__('Could not add the user')) !!};

        function showErrors(errors) {
            document.querySelectorAll('#user-add-form .pnl-field').forEach(function (f) {
                f.classList.remove('is-error');
                var old = f.querySelector('.pnl-error');
                if (old) old.remove();
            });
            Object.keys(errors || {}).forEach(function (name) {
                var input = document.querySelector('#user-add-form [name="' + name + '"]');
                var field = input && input.closest('.pnl-field');
                if (!field) return;
                field.classList.add('is-error');
                var span = document.createElement('span');
                span.className = 'pnl-error';
                span.setAttribute('role', 'alert');
                span.textContent = errors[name][0];
                field.appendChild(span);
            });
        }

        document.addEventListener('click', function (e) {
            if (!e.target.closest('#user-add-save')) return;
            e.preventDefault();
            var form = document.getElementById('user-add-form');
            $.ajax({
                method: 'POST',
                url: URL,
                data: { _token: LA.token, email: form.email.value, password: form.password.value, name: form.name.value },
                success: function (response) {
                    window.adminModal.close('add-user-modal');
                    form.reset();
                    showErrors({});
                    if (typeof toastr !== 'undefined') toastr.success(response.message);
                    $.admin.reload();
                },
                error: function (xhr) {
                    var body = xhr.responseJSON || {};
                    if (xhr.status === 422 && body.errors) {
                        showErrors(body.errors);
                    } else if (typeof toastr !== 'undefined') {
                        toastr.error(FAIL);
                    }
                }
            });
        });
    })();
</script>

{{-- The profile page's row actions (accept / reject a join request, make / remove an admin, kick a member): the panel's own confirm and toast
     (adminConfirm / adminToast of panel-kit.js), plain fetch. One listener for the page's whole life (a pjax visit renders this again). --}}
@php
$agencyActionsText = [
    'accept' => [__('are_you_sure_accept'), __('failed_accept_request')],
    'reject' => [__('are_you_sure_reject'), __('failed_reject_request')],
    'make-admin' => [__('are_you_sure_make_admin'), __('failed_make_admin')],
    'remove-admin' => [__('are_you_sure_remove_admin'), __('failed_make_admin')],
    'kick' => [__('are_you_sure_remove_member'), __('failed_make_admin')],
];
@endphp
window.agencyActionsCsrf = @json(csrf_token());
window.agencyActionsText = Object.assign(window.agencyActionsText || {}, @json($agencyActionsText));
if (!window.agencyActionsBound) {
    window.agencyActionsBound = true;
    var agencyActions = {
        '.accept-btn': ['accept', 'accept_join', true],
        '.reject-btn': ['reject', 'reject_join', true],
        '.make-admin-btn': ['make-admin', 'admin', false],
        '.remove-admin-btn': ['remove-admin', 'admin', false],
        '.kick-member-btn': ['kick', 'kick', false]
    };
    document.addEventListener('click', function (event) {
        Object.keys(agencyActions).forEach(function (selector) {
            var button = event.target.closest(selector);
            if (!button) { return; }
            var action = agencyActions[selector];
            var text = window.agencyActionsText[action[0]];
            window.adminConfirm({message: text[0]}).then(function (yes) {
                if (!yes) { return; }
                var body = new URLSearchParams({_token: window.agencyActionsCsrf});
                fetch('/admin/agencies/' + action[1] + '/' + encodeURIComponent(button.getAttribute('data-id')), {
                    method: 'POST',
                    headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'},
                    credentials: 'same-origin',
                    body: body
                }).then(function (res) {
                    return res.json().catch(function () { return {}; });
                }).then(function (response) {
                    if (!response.status) {
                        window.adminToast({type: 'error', message: response.message || text[1]});
                        return;
                    }
                    window.adminToast({type: 'success', message: response.message});
                    if (action[2]) {
                        var url = new URL(window.location.href);
                        url.searchParams.set('tab', 'requests');
                        window.location.href = url.toString();
                    } else {
                        window.location.reload();
                    }
                }).catch(function () {
                    window.adminToast({type: 'error', message: text[1]});
                });
            });
        });
    });
}

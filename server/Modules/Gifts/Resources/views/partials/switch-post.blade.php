{{-- One switch that posts its state when it is flipped (moved from the base, as plain JavaScript). $switchId: the input id, $switchUrl: where it posts,
     $switchKey: the field name, $switchReload (optional): reload the page when the post succeeds instead of logging the answer. --}}
(function () {
    var box = document.getElementById(@json($switchId));
    if (!box) { return; }
    box.addEventListener('change', function () {
        var body = new URLSearchParams();
        body.set(@json($switchKey), box.checked);
        fetch(@json($switchUrl), {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': LA.token, 'Accept': 'application/json' },
            body: body
        }).then(function (response) {
            if (!response.ok) { throw response; }
            return response.text();
        }).then(function (answer) {
@if (! empty($switchReload))
            $.admin.reload();
@else
            console.log(answer);
@endif
        }).catch(function (error) {
            console.error(error);
@if (! empty($switchReload))
            window.adminToast({ type: 'error', message: @json(__('An error occurred while updating!')) });
@endif
        });
    });
})();

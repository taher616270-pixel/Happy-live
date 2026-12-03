/*
 * Approve / reject buttons of the country banner requests list. Bound once for the panel. The screen hands over, in #banners-request-config (data-*):
 *   data-translations  the dialog words (json)
 * Every word comes from the server; nothing here is spelled in a language.
 */
(function (w, d) {
    'use strict';
    if (!w.jQuery) return;
    var $ = w.jQuery;

    function read() {
        var el = d.getElementById('banners-request-config');
        if (!el) return null;
        try {
            return JSON.parse(el.dataset.translations || '{}');
        } catch (e) {
            return null;
        }
    }

    function decide(t, kind, url) {
        w.Swal.fire({
            title: t[kind],
            type: 'question',
            showCancelButton: true,
            confirmButtonText: t.yes,
            cancelButtonText: t.cancel,
        }).then(function (result) {
            if (!result.value) return;
            w.Swal.fire({title: t.processing, allowOutsideClick: false, didOpen: function () { w.Swal.showLoading(); }});
            fetch(url, {
                method: 'POST',
                headers: {'X-CSRF-TOKEN': w.LA.token, 'Accept': 'application/json'},
            }).then(function (res) { return res.json(); }).then(function (res) {
                w.Swal.close();
                if (res.success) {
                    w.Swal.fire({title: res.message || t.success, type: 'success', timer: 2000, showConfirmButton: false});
                    $.pjax.reload('#pjax-container');
                } else {
                    w.Swal.fire(t.errorTitle, res.message || t.error, 'error');
                }
            }).catch(function () {
                w.Swal.fire(t.errorTitle, t.error, 'error');
            });
        });
    }

    $(d).off('click.bannersRequest').on('click.bannersRequest', '.approve-btn, .reject-btn', function (e) {
        var t = read();
        if (!t) return;
        e.preventDefault();
        decide(t, $(this).hasClass('approve-btn') ? 'approve' : 'reject', this.dataset.url);
    });
})(window, document);

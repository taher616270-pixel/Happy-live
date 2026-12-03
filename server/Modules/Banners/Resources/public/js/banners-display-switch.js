/*
 * The per-placement switches of the home carousels list. Bound once for the panel. The screen hands over, in #banners-switch-config (data-*):
 *   data-url           where a switch posts to
 *   data-translations  the words (json): error
 */
(function (w, d) {
    'use strict';
    if (!w.jQuery) return;
    var $ = w.jQuery;

    function config() {
        var el = d.getElementById('banners-switch-config');
        if (!el) return null;
        try {
            return {url: el.dataset.url, t: JSON.parse(el.dataset.translations || '{}')};
        } catch (e) {
            return null;
        }
    }

    function lock(on) {
        $('.display-switch').prop('disabled', on);
    }

    $(d).off('change.bannersSwitch').on('change.bannersSwitch', '.display-switch', function () {
        var c = config();
        if (!c) return;
        var box = this;
        var payload = {
            home_carousel_id: box.dataset.homeCarouselId,
            display_type: box.dataset.displayType,
            status: box.checked ? 1 : 0,
        };
        lock(true);
        $.ajax({
            url: c.url,
            method: 'POST',
            data: payload,
            headers: {'X-CSRF-TOKEN': w.LA.token, 'Accept': 'application/json'},
        }).done(function (res) {
            w.toastr.clear();
            if (!res.success) {
                box.checked = !payload.status;
                w.toastr.error(res.message);
                return;
            }
            box.dataset.id = res.display_id || 0;
            w.toastr.success(res.message);
            $.pjax.reload('#pjax-container');
        }).fail(function (xhr) {
            box.checked = !payload.status;
            w.toastr.clear();
            var body = xhr.responseJSON;
            var message = (body && body.message) || c.t.error;
            if (body && body.errors) {
                message = $.map(body.errors, function (list) { return list; }).join('\n');
            }
            w.toastr.error($('<div>').text(message).html().replace(/\n/g, '<br>'));
        }).always(function () {
            lock(false);
        });
    });
})(window, document);

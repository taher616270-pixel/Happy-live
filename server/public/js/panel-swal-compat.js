/*
 * Every confirm and every notice of the panel is the kit's (owner 10-24, item 16: the old white SweetAlert box in dark mode, grey text,
 * purple button): a Swal.fire / swal() that only asks (showCancelButton) is window.adminConfirm - the kit modal, themed, kit buttons - and
 * its preConfirm runs after "yes"; one that only tells (a title, a text, an icon) is window.adminToast. The answer has SweetAlert's shape
 * ({isConfirmed, value, dismiss}), so laravel-admin's generated scripts (grid delete, batch delete, row actions, form delete) and every
 * caller keep working unchanged. Only a dialog that is a small form (input, html with tags, a hook) still opens SweetAlert itself, for the
 * features that draw one; the base draws none.
 *
 * Below the kit's two doors: one SweetAlert2 for the rest, v11 (public/vendor/sweetalert2, in the head-js bundle).
 *
 * laravel-admin's own generated JavaScript (grid delete, batch delete, row actions, form confirm, Dialog/Form actions) is written
 * for v7: swal({type: 'warning', ...}), swal(message, '', 'success'), result.value / result.dismiss. Panel pages are written for
 * v11: Swal.fire({icon: 'warning', ...}), result.isConfirmed. v11 still returns value/dismiss, so the only thing the old calls
 * need is `type` -> `icon`, the removed button-class options and the lifecycle hooks v8 renamed (v11 ignores onOpen & co. silently);
 * this keeps them working on the one version.
 */
(function (w) {
    'use strict';

    var Swal = w.Swal;
    if (!Swal || Swal.__panelCompat) {
        return;
    }
    var fire = Swal.fire;
    var HOOKS = { onBeforeOpen: 'willOpen', onOpen: 'didOpen', onRender: 'didRender', onClose: 'willClose', onAfterClose: 'didClose', onDestroy: 'didDestroy' };

    function v11Options(options) {
        if (!options || typeof options !== 'object' || Array.isArray(options)) {
            return options;
        }
        var out = {};
        Object.keys(options).forEach(function (key) {
            out[key] = options[key];
        });
        if (out.type !== undefined) {
            if (out.icon === undefined) {
                out.icon = out.type;
            }
            delete out.type;
        }
        if (out.confirmButtonClass !== undefined || out.cancelButtonClass !== undefined) {
            out.customClass = Object.assign({}, out.customClass);
            if (out.confirmButtonClass !== undefined && out.customClass.confirmButton === undefined) {
                out.customClass.confirmButton = out.confirmButtonClass;
            }
            if (out.cancelButtonClass !== undefined && out.customClass.cancelButton === undefined) {
                out.customClass.cancelButton = out.cancelButtonClass;
            }
            delete out.confirmButtonClass;
            delete out.cancelButtonClass;
        }
        delete out.useRejections;
        Object.keys(HOOKS).forEach(function (old) {
            if (out[old] !== undefined) {
                if (out[HOOKS[old]] === undefined) {
                    out[HOOKS[old]] = out[old];
                }
                delete out[old];
            }
        });

        return out;
    }

    var FORM_KEYS = ['input', 'inputOptions', 'inputValue', 'footer', 'willOpen', 'didOpen', 'didRender', 'willClose', 'didClose', 'onOpen', 'onBeforeOpen', 'onRender', 'onClose'];

    // swal('Title', 'text', 'success') and Swal.fire({...}) as one options object
    function asOptions(args) {
        if (args[0] && typeof args[0] === 'object' && !Array.isArray(args[0])) {
            return v11Options(args[0]);
        }
        return { title: args[0], text: args[1], icon: args[2] };
    }

    function plainText(value) {
        if (value === undefined || value === null) return '';
        var text = String(value);
        return /<[a-z!\/]/i.test(text) ? null : text;   // markup is a form the kit does not draw
    }

    function isKitDialog(o) {
        if (FORM_KEYS.some(function (k) { return o[k] !== undefined; })) return false;
        return plainText(o.title) !== null && plainText(o.text) !== null && plainText(o.html) !== null;
    }

    function tone(o) {
        if (o.icon === 'error' || /^#(d|e|f)[0-9a-f]{2}|^#c[0-9a-f]{5}|red/i.test(String(o.confirmButtonColor || ''))) return 'danger';
        return o.icon === 'warning' ? 'warning' : 'default';
    }

    function kitFire(o) {
        var title = plainText(o.title), text = plainText(o.text) || plainText(o.html) || '';
        if (!o.showCancelButton) {
            var type = ({success: 'success', error: 'error', warning: 'warning'})[o.icon] || 'info';
            if (w.adminToast && (title || text)) w.adminToast({type: type, title: text ? title : undefined, message: text || title});
            return Promise.resolve({isConfirmed: true, isDismissed: false, value: true});
        }
        return w.adminConfirm({title: text ? title : '', message: text || title, confirmText: o.confirmButtonText, cancelText: o.cancelButtonText, tone: tone(o)})
            .then(function (yes) {
                if (!yes) return {isConfirmed: false, isDismissed: true, dismiss: 'cancel'};
                if (typeof o.preConfirm !== 'function') return {isConfirmed: true, isDismissed: false, value: true};
                return Promise.resolve(o.preConfirm()).then(function (value) {
                    return value === false ? {isConfirmed: false, isDismissed: true, dismiss: 'cancel'} : {isConfirmed: true, isDismissed: false, value: value === undefined ? true : value};
                });
            });
    }

    Swal.fire = function () {
        var args = Array.prototype.slice.call(arguments);
        var options = asOptions(args);
        if (w.adminConfirm && isKitDialog(options)) {
            return kitFire(options);
        }
        if (args.length) {
            args[0] = v11Options(args[0]);
        }

        return fire.apply(Swal, args);
    };

    // swal(...) / sweetAlert(...) as laravel-admin calls them: a plain function with the same statics (close, isVisible, ...).
    var swal = function () {
        return Swal.fire.apply(Swal, arguments);
    };
    Object.getOwnPropertyNames(Swal).forEach(function (name) {
        if (['length', 'name', 'prototype', 'arguments', 'caller', 'fire'].indexOf(name) === -1) {
            try {
                swal[name] = Swal[name];
            } catch (e) { /* read-only */ }
        }
    });
    swal.fire = Swal.fire;

    Swal.__panelCompat = true;
    w.swal = w.sweetAlert = swal;
}(window));

$(document).ready(function () {
    $('.view-description').click(function (e) {
        e.preventDefault();

        var description = $(this).data('description');

        $('#modalDescriptionContent').text(description);

        window.adminModal.open('descriptionModal');
    });

    $('.view-image').click(function (e) {
        e.preventDefault();
        var imgSrc = $(this).data('img');
        $('#modalImageContent').attr('src', imgSrc);
        window.adminModal.open('imageModal');
    });

    $(document).on('click', '[data-toggle="modal"]', function () {
       setTimeout(function () {
           $('html, body').animate({ scrollTop: 300 }, 300);
       }, 200);
    });
});

$(document).on('ajaxComplete', function (event, xhr, settings) {
    if (xhr.responseJSON && xhr.responseJSON.data) {
        let data = xhr.responseJSON.data;

        let btn = $('.grid-row-action[data-key="' + data.id + '"] a');
        if (btn.length) {
            btn.find('i').attr('class', data.icon);
            btn.find('span').text(data.label);
        }
    }
});



document.addEventListener('DOMContentLoaded', function () {

    function sendRequest(url) {
        return fetch(url, {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': LA.token,
                'Accept': 'application/json',
            },
        }).then(res => res.json());
    }

    function handleAction(button, actionType) {
        button.addEventListener('click', function(e){
            e.preventDefault();

            // Rendered per request in the admin's language by
            // resources/views/admin/partials/panel-i18n.blade.php.
            const t = window.adminI18n || {};
            const messages = {
                approve: { title: t.confirm_approve, confirm: t.yes, cancel: t.cancel },
                reject: { title: t.confirm_reject, confirm: t.yes, cancel: t.cancel },
            };

            // the kit confirm and the kit toast (owner 10-24 item 16: no SweetAlert box in the panel)
            window.adminConfirm({message: messages[actionType].title, confirmText: messages[actionType].confirm, cancelText: messages[actionType].cancel, tone: actionType === 'reject' ? 'danger' : 'default'}).then((yes) => {
                if (!yes) return;
                const url = button.dataset.url;
                sendRequest(url).then(res => {
                    if (res.success) {
                        window.adminToast({type: 'success', message: res.message || t.action_done});
                        $.pjax.reload('#pjax-container'); // refresh the table instead of removing the row
                    } else {
                        window.adminToast({type: 'error', title: t.error, message: res.message || t.action_failed});
                    }
                }).catch(() => {
                    window.adminToast({type: 'error', title: t.error, message: t.action_failed});
                });
            });
        });
    }

    document.querySelectorAll('.approve-btn').forEach(btn => handleAction(btn, 'approve'));
    document.querySelectorAll('.reject-btn').forEach(btn => handleAction(btn, 'reject'));
});

// Navbar hide on scroll down, show on scroll up
(function() {
    'use strict';

    const navbar = document.querySelector('.navbar.navbar-static-top');
    if (!navbar) {
        return;
    }

    let lastScrollTop = 0;
    const scrollThreshold = 30;

    window.addEventListener('scroll', function() {
        const currentScroll = window.pageYOffset || document.documentElement.scrollTop;

        // Always show at top of page
        if (currentScroll <= 0) {
            navbar.classList.remove('navbar-hidden');
            lastScrollTop = 0;
            return;
        }

        // Check scroll direction
        if (currentScroll > lastScrollTop + scrollThreshold) {
            // Scrolling DOWN - hide navbar
            navbar.classList.add('navbar-hidden');
            lastScrollTop = currentScroll;
        } else if (currentScroll < lastScrollTop - scrollThreshold) {
            // Scrolling UP - show navbar
            navbar.classList.remove('navbar-hidden');
            lastScrollTop = currentScroll;
        }
    });
})();

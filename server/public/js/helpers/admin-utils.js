window.copyToClipboard = function (elementId) {
    const text = document.getElementById(elementId)?.textContent;
    if (text) {
        navigator.clipboard.writeText(text).then(() => {
            if (typeof toastr !== 'undefined') {
                toastr.success(window.adminI18n && window.adminI18n.copied || "");
            } else {
                alert(window.adminI18n && window.adminI18n.copied || "");
            }
        }).catch(err => {
            console.error("Failed to copy:", err);
        });
    }
};

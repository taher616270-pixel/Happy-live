<?php

// Grid CSS, the language direction and the panel's toast.

if (!function_exists('gridStyles')) {
    /**
     * Retired (one presentation, the kit). This used to hand every grid a stylesheet of its own: light-theme hex colours with
     * !important on `.grid-table` (header, rows, hover), the pagination, the quick search and every Bootstrap modal (a purple gradient header),
     * which beat the kit's tokens and broke the dark theme on each screen that called it. The few classes still in use (.ug-entity-*, .ug-loader,
     * .btn-circle) are the kit's now (public/css/panel-kit.css, section 9). The function stays only so the features that still call it keep
     * working; it prints nothing, and each feature deletes its call (tests/baselines/panel-admin-inline-assets-ratchet.json counts them down).
     */
    function gridStyles(): string
    {
        return '';
    }
}

if (!function_exists('isRtl')) {
    /**
     * Whether a language is written right to left, from the languages table (Language::isRtl), not from a
     * hard-coded list of codes: Urdu is RTL and enabled, and `=== 'ar'` gave it a left-to-right panel.
     * Defaults to the current locale.
     */
    function isRtl(?string $locale = null): bool
    {
        return \App\Models\Language::isRtl($locale ?? app()->getLocale());
    }
}

if (!function_exists('admin_toast')) {
    /**
     * The panel's one toast (see App\Admin\Support\Toast): flashes it for the next page, on top of the vendor's admin_toastr.
     * $type is success|error|warning|info; $code is the stable error code, when the message is a catalogued error.
     */
    function admin_toast(string $message, string $type = 'success', ?string $code = null): void
    {
        \App\Admin\Support\Toast::flash($message, $type, $code);
    }
}

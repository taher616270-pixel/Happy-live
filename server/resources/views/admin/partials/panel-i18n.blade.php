{{--
    Text the panel's static scripts (public/js/laravel_admin.js, the
    notification bell's modal.js, the videos manager, the kit) put on screen, rendered
    per request in the admin's own language. Those files used to spell it in
    Arabic whatever language the panel was in.
    Guarded by tests/Unit/Audit/PanelScriptsSpeakThePanelLanguageTest.
--}}
<script>
    window.adminI18n = {{ Js::from([
        'locale' => app()->getLocale(),
        'confirm_approve' => __('Are you sure you want to approve this request?'),
        'confirm_reject' => __('Are you sure you want to reject this request?'),
        'yes' => __('Yes'),
        'cancel' => __('Cancel'),
        'copied' => __('Copied'),
        'press_ctrl_c' => __('Press Ctrl+C to copy'),
        'confirm_remove_file' => __('Remove this file?'),
        'error' => __('Error'),
        'action_done' => __('Action completed successfully!'),
        'action_failed' => __('An error occurred!'),
        'just_now' => __('Just now'),
        'mark_all_read_failed' => __('Could not mark all notifications as read.'),
        'delete_failed' => __('Delete failed'),
        'connection_error' => __('Connection error'),
        'unknown_error' => __('Unknown error'),
        'close' => __('Close'),
        'number_invalid' => __('Type a number, like 25 or 2.5.'),
        'number_min' => __('The number must be at least :limit.'),
        'number_max' => __('The number must be at most :limit.'),
    ]) }};
</script>

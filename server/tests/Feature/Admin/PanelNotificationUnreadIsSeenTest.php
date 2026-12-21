<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use PHPUnit\Framework\TestCase;

/**
 * Owner, 2026-11-10: "how do I know the notification I opened from the one I did not?". The row carried `unread` (the class modal.js and the row handlers
 * toggle) while the stylesheet only styled `is-unread`, so no unread row was ever drawn differently. The class the markup writes, the class the script toggles and
 * the class the stylesheet styles are one word, and an unread row differs by more than colour (a tint, a dot, a bold title).
 */
final class PanelNotificationUnreadIsSeenTest extends TestCase
{
    private static function root(): string
    {
        return dirname(__DIR__, 3);
    }

    private static function css(): string
    {
        $manifest = json_decode((string) file_get_contents(self::root() . '/public/build/panel/manifest.json'), true);

        return preg_replace('/\s+/', '', (string) file_get_contents(self::root() . '/public/build/panel/' . basename((string) $manifest['bundles']['css-ui']['file']))) ?? '';
    }

    public function test_the_class_of_an_unread_row_is_the_one_the_stylesheet_styles(): void
    {
        $markup = (string) file_get_contents(self::root() . '/resources/views/panel/partials/notification-list.blade.php');
        $script = (string) file_get_contents(self::root() . '/public/js/modal.js');

        $this->assertStringContainsString("'unread' => ! \$notif->is_read", $markup);
        $this->assertStringContainsString("classList.remove('unread')", $script);
        $this->assertStringContainsString('.pnl-notif__item.unread{background:var(--accent-pill)}', self::css(), 'the served bundle must style the class the markup writes');
    }

    public function test_an_unread_row_has_a_dot_and_a_bold_title_and_a_read_one_a_quiet_title(): void
    {
        $css = self::css();

        $this->assertStringContainsString('.pnl-notif__item.unread:before{content:"";', $css);
        $this->assertStringContainsString('.pnl-notif__item.unread.pnl-notif__title{font-weight:var(--fw-bold)}', $css);
        $this->assertStringContainsString('.pnl-notif__item:not(.unread).pnl-notif__title{font-weight:var(--fw-regular);color:var(--text-secondary)}', $css);
    }

    public function test_mark_all_as_read_is_a_button_of_the_head_not_hidden_inside_the_menu(): void
    {
        $bell = (string) file_get_contents(self::root() . '/resources/views/panel/partials/notification-bell.blade.php');

        $this->assertMatchesRegularExpression('/<div class="pnl-notif__acts">\s*<button[^>]*id="markAllReadBtn"/', $bell);
        $this->assertDoesNotMatchRegularExpression('/role="menu">\s*<button[^>]*markAllReadBtn/', $bell);
    }
}

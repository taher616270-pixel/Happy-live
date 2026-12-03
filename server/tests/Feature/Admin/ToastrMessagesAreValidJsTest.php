<?php

namespace Tests\Feature\Admin;

use Tests\TestCase;

/**
 * laravel-admin printed `toastr.error('{!! $message !!}')`. An apostrophe in the message (Turkish "URL'si",
 * "URL'den", or an exception text) ended the JS string early, the script threw, and the admin never saw the notice.
 * resources/views/vendor/admin/partials/toastr.blade.php now prints the message with @json.
 */
class ToastrMessagesAreValidJsTest extends TestCase
{
    public function test_the_message_cannot_close_the_script_tag(): void
    {
        admin_toastr('</script><img src=x onerror=1>', 'error');
        $html = view('admin::partials.toastr')->render();

        $this->assertSame(1, substr_count($html, '</script>'));
        $this->assertStringNotContainsString('<img', $html);
    }
}

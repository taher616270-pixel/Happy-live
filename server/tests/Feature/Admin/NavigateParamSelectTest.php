<?php

namespace Tests\Feature\Admin;

use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * select[data-navigate-param="<name>"] (panel-kit.js): a changed value goes into ?<name>= of the current address, every other parameter stays,
 * ?page= is dropped, an empty value removes the parameter; the address is loaded through pjax where the panel has it.
 */
class NavigateParamSelectTest extends TestCase
{
    private function js(): string
    {
        return (string) file_get_contents(public_path('js/panel-kit.js'));
    }

    public function test_the_address_is_built_from_the_current_one(): void
    {
        $this->assertSame(1, preg_match('#/\* navigateUrl:start[^*]*\*/(.*?)/\* navigateUrl:end \*/#s', $this->js(), $m), 'the pure function is marked');
        $cases = [
            ['/admin/tickets', 'status', 'open', '/admin/tickets?status=open'],
            ['/admin/tickets?q=a%20b&status=closed', 'status', 'open', '/admin/tickets?q=a+b&status=open'],
            ['/admin/tickets?q=x&status=open', 'status', '', '/admin/tickets?q=x'],
            ['/admin/tickets?status=open&page=4', 'status', 'closed', '/admin/tickets?status=closed'],
            ['/admin/tickets?status=open', 'page', '2', '/admin/tickets?status=open&page=2'],
            ['/admin/tickets?x[]=1', 'status', 'a&b=c', '/admin/tickets?x%5B%5D=1&status=a%26b%3Dc'],
        ];
        $script = $m[1] . 'process.stdout.write(JSON.stringify(' . json_encode($cases) . '.map(([h, n, v]) => navigateUrl(h, n, v))));';
        $run = new Process(['node', '-e', $script]);
        $run->run();
        $this->assertSame(0, $run->getExitCode(), $run->getErrorOutput());
        $this->assertSame(array_column($cases, 3), json_decode($run->getOutput(), true));
    }

    public function test_the_hook_listens_to_change_and_goes_through_pjax_when_it_can(): void
    {
        $js = $this->js();
        $this->assertStringContainsString("closest('select[data-navigate-param]')", $js);
        $this->assertStringContainsString("document.addEventListener('change'", $js);
        $this->assertStringContainsString("window.jQuery.pjax({url: target, container: '#pjax-container'})", $js);
        $this->assertStringContainsString('window.location.assign(target)', $js);
    }

    public function test_the_kit_library_has_an_arabic_entry_for_it(): void
    {
        $entry = \App\Admin\Support\KitLibrary::entries()['navigate-param'];
        $this->assertStringContainsString('data-navigate-param="status"', $entry['examples'][0]['code']);
        $ar = json_decode((string) file_get_contents(resource_path('lang/ar.json')), true);
        $this->assertMatchesRegularExpression('/\p{Arabic}/u', (string) ($ar[$entry['when']] ?? ''));
    }
}

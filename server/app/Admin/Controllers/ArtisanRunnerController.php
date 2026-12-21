<?php

declare(strict_types=1);

namespace App\Admin\Controllers;

use App\Admin\Controllers\MainController;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Layout\Content;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Console\Input\StringInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Throwable;

/**
 * Owner-only Artisan console inside the authenticated admin panel.
 *
 * This runs registered Laravel Artisan commands in the application process.
 * It never invokes a shell, a system binary, eval(), or user-supplied PHP.
 */
final class ArtisanRunnerController extends MainController
{
    public $permission_name = 'artisan-runner';

    public function index(Content $content)
    {
        $this->assertPlatformAdmin();

        return $content
            ->title(__('Artisan Command Runner'))
            ->description(__('Run Laravel Artisan commands on this application server.'))
            ->body(view('admin.artisan_runner'));
    }

    public function execute(Request $request)
    {
        $this->assertPlatformAdmin();

        $data = $request->validate([
            'command' => ['required', 'string', 'max:1000'],
        ]);

        $command = trim($data['command']);
        $command = preg_replace('/^php\s+artisan\s+/i', '', $command);
        $command = preg_replace('/^artisan\s+/i', '', $command);

        if ($command === '' || preg_match('/[\r\n\x00]/', $command)) {
            return response()->json(['ok' => false, 'output' => __('Enter one Artisan command.')], 422);
        }

        // This authenticated admin-panel runner has no interactive terminal.
        // Submitting an explicit feature install is the admin's confirmation.
        if (preg_match('/^feature:install\\s+.+\\s--apply(?:\\s|$)/', $command)
            && ! preg_match('/(?:^|\\s)--force(?:\\s|$)/', $command)) {
            $command .= ' --force';
        }

        $input = new StringInput($command);
        $name = $input->getFirstArgument();
        if (!is_string($name) || $name === '') {
            return response()->json(['ok' => false, 'output' => __('Invalid Artisan command.')], 422);
        }

        // The console kernel resolves the registered command and returns a
        // normal non-zero result for unknown commands; no shell is involved.
        $artisan = app(\App\Console\Kernel::class);

        $output = new BufferedOutput();
        $startedAt = microtime(true);

        try {
            $exitCode = $artisan->handle($input, $output);
            $text = trim($output->fetch());
            Log::notice('admin.artisan_runner.executed', [
                'admin_id' => Admin::user()->id,
                'command' => $name,
                'exit_code' => $exitCode,
                'duration_ms' => (int) ((microtime(true) - $startedAt) * 1000),
            ]);

            return response()->json([
                'ok' => $exitCode === 0,
                'exit_code' => $exitCode,
                'output' => $text !== '' ? $text : __('Command finished without console output.'),
            ], 200);
        } catch (Throwable $e) {
            Log::error('admin.artisan_runner.failed', [
                'admin_id' => Admin::user()->id,
                'command' => $name,
                'exception' => get_class($e),
                'message' => $e->getMessage(),
            ]);

            return response()->json([
                'ok' => false,
                'output' => $e->getMessage(),
            ], 500);
        }
    }

    private function assertPlatformAdmin(): void
    {
        $user = Admin::user();
        abort_unless($user && (method_exists($user, 'isPlatformAdmin')
            ? $user->isPlatformAdmin()
            : ($user->isAdministrator() || $user->can('*'))), 403);
    }
}

<?php

namespace App\Console\Commands;

use App\Support\FcmHealthCheck;
use Illuminate\Console\Command;

/**
 * Read-only push-notification health check, run by the deploy tool
 * after every deploy. Sends nothing: FCM validate_only.
 * Exit 0 = FCM accepted the credential and project; 1 = it did not.
 */
class CheckFcmHealth extends Command
{
    protected $signature = 'appgo:fcm-check';

    protected $description = 'Validate the Firebase push credential against FCM v1 (validate_only, nothing is delivered)';

    public function handle(): int
    {
        $result = FcmHealthCheck::run();

        $who = sprintf('project=%s sa=%s', $result['project_id'] ?? '-', $result['client_email'] ?? '-');

        if ($result['ok']) {
            $this->info("FCM OK ({$who}, HTTP {$result['status']})");

            return self::SUCCESS;
        }

        \App\Services\Notifications\Notifier::sendSafely('admin_push_unhealthy', 'admins', ['reason' => (string) ($result['error'] ?? $result['stage'] ?? '')]);
        $this->error(sprintf(
            'FCM BROKEN at %s (%s%s): %s',
            $result['stage'],
            $who,
            $result['status'] !== null ? ", HTTP {$result['status']}" : '',
            $result['error']
        ));

        return self::FAILURE;
    }
}

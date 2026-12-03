<?php

namespace App\Http\Controllers;

use Encore\Admin\Layout\Content;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Queue job monitor
 */
class QueueMonitorController extends Controller
{
    /**
     * Shows the state of the queued jobs
     */
    public function queueStatus()
    {
        try {
            // the jobs waiting in the queue
            $pendingJobs = DB::table('jobs')
                ->select('id', 'queue', 'payload', 'attempts', 'created_at')
                ->orderBy('id', 'desc')
                ->limit(50)
                ->get()
                ->map(function ($job) {
                    $payload = json_decode($job->payload, true);
                    return [
                        'id' => $job->id,
                        'queue' => $job->queue,
                        'job_class' => $payload['displayName'] ?? 'Unknown',
                        'attempts' => $job->attempts,
                        'created_at' => $job->created_at,
                    ];
                });

            // the failed jobs
            $failedJobs = DB::table('failed_jobs')
                ->select('id', 'connection', 'queue', 'payload', 'exception', 'failed_at')
                ->orderBy('id', 'desc')
                ->limit(20)
                ->get()
                ->map(function ($job) {
                    $payload = json_decode($job->payload, true);
                    return [
                        'id' => $job->id,
                        'queue' => $job->queue,
                        'job_class' => $payload['displayName'] ?? 'Unknown',
                        'exception' => substr($job->exception, 0, 200) . '...',
                        'failed_at' => $job->failed_at,
                    ];
                });

            return response()->json([
                'status' => 'success',
                'data' => [
                    'pending_jobs' => $pendingJobs,
                    'failed_jobs' => $failedJobs,
                    'pending_count' => $pendingJobs->count(),
                    'failed_count' => $failedJobs->count(),
                ],
            ]);

        } catch (\Exception $e) {
            Log::error('Failed to get queue status', [
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'status' => 'error',
                'message' => __('api_responses.something_went_wrong'),
            ], 500);
        }
    }

    /**
     * Renders the monitor page
     */
    public function monitorPage(Content $content)
    {
        return $content->title(__('Queue Monitor'))->body(view('admin.queue-monitor'));
    }
}

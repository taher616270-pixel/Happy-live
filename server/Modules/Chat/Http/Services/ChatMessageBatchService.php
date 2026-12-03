<?php

namespace Modules\Chat\Http\Services;

use Modules\Chat\Entities\ChatMessage;
use Illuminate\Support\Facades\DB;

class ChatMessageBatchService
{
 
    private const BATCH_SIZE = 5;

 
    private const BATCH_SLEEP_MS = 100;

    public function markMessagesAsReceivedInBatch(array $roomIds, int $excludeUserId): array
    {
        if (empty($roomIds)) {
            \Modules\Chat\Support\ChatLog::logger()->warning('markMessagesAsReceivedInBatch: empty room IDs');
            return [
                'success' => true,
                'total_rooms' => 0,
                'total_messages_updated' => 0,
                'batches_processed' => 0,
                'duration_ms' => 0,
            ];
        }

        $startTime = microtime(true);
        $totalUpdated = 0;
        $batchCount = 0;
        $failedBatches = [];
        $maxRetries = 3;

        try {
            foreach (array_chunk($roomIds, self::BATCH_SIZE) as $chunk) {
                $retryCount = 0;
                $updated = 0;
                
                while ($retryCount < $maxRetries) {
                    try {
                        $batchCount++;
                        $updated = 0;
                        foreach ($chunk as $roomId) {
                            $updated += DB::transaction(function () use ($roomId, $excludeUserId) {
                                return ChatMessage::where('chat_room_id', $roomId)
                                    ->where('user_id', '!=', $excludeUserId)
                                    ->where('status', 'sended')
                                    ->update(['status' => 'received']);
                            });
                        }

                        $totalUpdated += $updated;
                        break;

                    } catch (\Exception $e) {
                        $retryCount++;

                        if ($e instanceof \Illuminate\Database\QueryException && (int) ($e->errorInfo[1] ?? 0) === 1213 && $retryCount < $maxRetries) {
                            usleep(pow(2, $retryCount - 1) * 100 * 1000);
                            continue;
                        }

                        $failedBatches[] = [
                            'batch_number' => $batchCount,
                            'rooms' => $chunk,
                            'error' => get_class($e),
                            'retry_count' => $retryCount,
                        ];

                        \Modules\Chat\Support\ChatLog::logger()->error('Batch update failed', [
                            'batch_number' => $batchCount,
                            'rooms_in_batch' => count($chunk),
                            'exception' => $e,
                            'retry_count' => $retryCount,
                        ]);
                        break;
                    }
                }

                if ($batchCount < ceil(count($roomIds) / self::BATCH_SIZE)) {
                    usleep(self::BATCH_SLEEP_MS * 1000);
                }
            }

            $duration = (microtime(true) - $startTime) * 1000;

            return [
                'success' => empty($failedBatches),
                'total_rooms' => count($roomIds),
                'total_messages_updated' => $totalUpdated,
                'batches_processed' => $batchCount,
                'failed_batches' => $failedBatches,
                'duration_ms' => round($duration, 2),
            ];

        } catch (\Exception $e) {
            \Modules\Chat\Support\ChatLog::logger()->critical('Critical error in batch update', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return [
                'success' => false,
                'error' => $e->getMessage(),
                'total_rooms' => count($roomIds),
                'total_messages_updated' => $totalUpdated,
                'batches_processed' => $batchCount,
                'duration_ms' => round((microtime(true) - $startTime) * 1000, 2),
            ];
        }
    }
}

<?php

namespace Modules\Moment\Http\Services;

use Modules\Moment\Jobs\UploadMomentImageJob;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Modules\Moment\Entities\Moment;
use Modules\Moment\Http\Repositories\MomentRepository;

class MomentService extends MomentBaseModelService
{
    public function __construct(Moment $model, public MomentRepository $momentRepository)
    {
        parent::__construct($model);
    }

    public function getMomentsByType($type, $userId, $page, $currentUser)
    {
        switch ($type) {
            case 1:
                return $this->momentRepository->getUserMoments($userId ?? $currentUser, $page, $currentUser);
            case 2:
                return $this->momentRepository->getLikedMoments($currentUser, $page);
            // the old tabs (followed 3 and 6, popular 4, latest 5): the feed is one list now (GET moments/feed); an installed app that still asks answers an empty page
            case 3:
            case 4:
            case 5:
            case 6:
                return $this->momentRepository->emptyPage();
            default:
                return null;
        }
    }

    public function deleteMomentAndReport($momentId, $reportId)
    {
        // Find the moment by ID
        $moment = $this->momentRepository->findMomentById($momentId);
        if (!$moment) {
            return [
                'success' => false,
                'message' => 'Moment not found',
                'status' => 404,
            ];
        }

        // Find the report moment by ID and delete it
        $reportMoment = $this->momentRepository->findReportMomentById($reportId);
        if ($reportMoment) {
            $this->momentRepository->deleteReportMoment($reportMoment);
        }

        // Delete the moment
        $this->momentRepository->deleteMoment($moment);

        return [
            'success' => true,
            'message' => 'Moment and report successfully deleted',
            'status' => 200,
        ];
    }

    public function deleteMomentById($id)
    {
        $moment = $this->momentRepository->findMomentById($id);

        if (!$moment) {
            return [
                'success' => false,
                'message' => 'Item not found',
                'status' => 404,
            ];
        }

        // Only the author removes a moment: the id in the URL is anybody's.
        if ((int) $moment->user_id !== (int) Auth::id()) {
            return [
                'success' => false,
                'message' => 'Forbidden',
                'status' => 403,
            ];
        }

        // Perform delete operation
        $this->momentRepository->deleteMoment($moment);

        return [
            'success' => true,
            'message' => 'Success Deleted',
            'status' => 200,
        ];
    }

    public function createMoment($contacts, $request)
    {
        $userId = Auth::id();

        // Prevent posting empty content
        if (empty($contacts)) {
            return [
                'success' => false,
                'message' => 'Not allowed to post empty content',
            ];
        }

        // Create moment
        $moment = $this->momentRepository->createMoment([
            'user_id' => $userId,
            'description' => $contacts,
        ]);

        if (!$moment) {
            return [
                'success' => false,
                'message' => 'Try again',
            ];
        }
        if ($request->hasFile('multi_image')) {
            foreach ($request->file('multi_image') as $file) {

                if ($file && $file->isValid()) {
                    if (!Storage::disk('local')->exists('temp')) {
                        Storage::disk('local')->makeDirectory('temp');
                    }

                    $tempPath = $file->store('temp', 'local');

                    // stored before the answer: the phone lists the moments the moment the post answers, and a queued job left that list with the text and no picture
                    try {
                        UploadMomentImageJob::dispatchSync($moment->id, $tempPath);
                    } catch (\Throwable $e) {
                        Log::error('Moment image upload failed', ['moment_id' => $moment->id, 'error' => $e->getMessage()]);
                        $this->momentRepository->deleteMoment($moment);

                        return [
                            'success' => false,
                            'message' => 'Try again',
                        ];
                    }
                }
            }
        }

        return [
            'success' => true,
            'message' => 'Success',
        ];
    }

}

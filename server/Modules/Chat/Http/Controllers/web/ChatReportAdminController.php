<?php

namespace Modules\Chat\Http\Controllers\web;

use App\Admin\Controllers\MainController;
use Encore\Admin\Layout\Content;
use Modules\Chat\Entities\ChatReport;

class ChatReportAdminController extends MainController
{
    public $permission_name = 'chat-report';

    public function index(Content $content)
    {
        $filters = request()->validate([
            'target_type' => ['nullable', 'in:' . implode(',', ChatReport::targetTypes())],
            'reason' => ['nullable', 'in:' . implode(',', ChatReport::REASONS)],
            'reporter_id' => ['nullable', 'integer', 'min:1'],
            'reported_user_id' => ['nullable', 'integer', 'min:1'],
        ]);

        $reports = ChatReport::query()
            ->with([
                'messages',
                'reporter' => fn ($q) => $q->select('id', 'name', 'uid'),
                'reportedUser' => fn ($q) => $q->select('id', 'name', 'uid'),
            ])
            ->when($filters['target_type'] ?? null, fn ($q, $v) => $q->where('target_type', $v))
            ->when($filters['reason'] ?? null, fn ($q, $v) => $q->where('reason', $v))
            ->when($filters['reporter_id'] ?? null, fn ($q, $v) => $q->where('reporter_id', $v))
            ->when($filters['reported_user_id'] ?? null, fn ($q, $v) => $q->where('reported_user_id', $v))
            ->orderByDesc('id')
            ->paginate(20);

        return parent::index($content
            ->title(__('Chat Reports'))
            ->description(__('Reports users filed against a message, group or account'))
            ->view('chat::chat_reports', [
                'reports' => $reports,
                'targetTypes' => ChatReport::targetTypes(),
                'reasons' => ChatReport::REASONS,
            ]));
    }
}

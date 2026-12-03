<?php

namespace Modules\Profile\Admin\Controllers;

use App\Admin\Controllers\MainController;
use Encore\Admin\Layout\Content;
use Modules\Profile\Entities\ProfileReport;

/** The reports people filed against a person from his profile (the panel kit): browse-only, newest first. */
class ProfileReportsController extends MainController
{
    public $permission_name = 'profile-reports';

    public const PERMISSION = 'profile.browse-reports';

    public function index(Content $content)
    {
        if (! \Encore\Admin\Facades\Admin::user()->can('*')) {
            \Encore\Admin\Auth\Permission::check(self::PERMISSION);
        }

        $filters = request()->validate([
            'type' => ['nullable', 'in:' . implode(',', ProfileReport::TYPES)],
            'reporter_id' => ['nullable', 'integer', 'min:1'],
            'reported_user_id' => ['nullable', 'integer', 'min:1'],
        ]);

        $reports = ProfileReport::query()
            ->with([
                'reporter' => fn ($q) => $q->select('id', 'name', 'uid'),
                'reportedUser' => fn ($q) => $q->select('id', 'name', 'uid'),
            ])
            ->when($filters['type'] ?? null, fn ($q, $v) => $q->where('type', $v))
            ->when($filters['reporter_id'] ?? null, fn ($q, $v) => $q->where('reporter_id', $v))
            ->when($filters['reported_user_id'] ?? null, fn ($q, $v) => $q->where('reported_user_id', $v))
            ->orderByDesc('id')
            ->paginate(20);

        return $content
            ->title(__('Profile Reports'))
            ->description(__('Reports people filed against a person from his profile'))
            ->view('profile::reports', ['reports' => $reports, 'types' => ProfileReport::TYPES]);
    }
}

<?php

namespace Modules\Family\Http\Controllers\web;

use App\Admin\Controllers\MainController;
use Encore\Admin\Auth\Permission;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Layout\Content;
use Modules\Family\Entities\FamilyReport;

class FamilyReportController extends MainController
{
    public $permission_name = 'families-report';

    public const PERMISSION = 'families.browse-reports';

    public function index(Content $content)
    {
        if (! Admin::user()->can('*')) {
            Permission::check(self::PERMISSION);
        }

        $filters = request()->validate([
            'reason' => ['nullable', 'in:' . implode(',', FamilyReport::REASONS)],
            'family_id' => ['nullable', 'integer', 'min:1'],
            'reporter_id' => ['nullable', 'integer', 'min:1'],
        ]);

        $reports = FamilyReport::query()
            ->with([
                'family' => fn ($q) => $q->select('id', 'name', 'user_id'),
                'reporter' => fn ($q) => $q->select('id', 'name', 'uid'),
            ])
            ->when($filters['reason'] ?? null, fn ($q, $v) => $q->where('reason', $v))
            ->when($filters['family_id'] ?? null, fn ($q, $v) => $q->where('family_id', $v))
            ->when($filters['reporter_id'] ?? null, fn ($q, $v) => $q->where('reporter_id', $v))
            ->orderByDesc('id')
            ->paginate(20);

        // not parent::index(): it asks for a permission made from $permission_name, which this page does not have
        return $content
            ->title(__('Family Reports'))
            ->description(__('Reports users filed against a family'))
            ->view('family::family_reports', ['reports' => $reports, 'reasons' => FamilyReport::REASONS]);
    }
}

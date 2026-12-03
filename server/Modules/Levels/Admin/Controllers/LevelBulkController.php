<?php

namespace Modules\Levels\Admin\Controllers;

use App\Admin\Controllers\MainController;
use Encore\Admin\Auth\Permission;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Layout\Content;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Modules\Levels\Services\LevelBulkImages;
use Modules\Levels\Services\LevelCurveService;

/** Bulk creation of a ladder's levels with their pictures: one page, and one endpoint the page calls for each batch of files. */
class LevelBulkController extends MainController
{
    public $permission_name = 'level';

    public function __construct(private readonly LevelBulkImages $bulk) {}

    public function page(Content $content)
    {
        $this->allow('browse-level');

        return $content
            ->title(trans('Bulk create levels with images'))
            ->body(view('levels::admin.bulk', ['types' => $this->types(), 'perBatch' => 8, 'maxLevel' => LevelBulkImages::MAX_LEVEL]));
    }

    public function upload(Request $request): JsonResponse
    {
        $this->allow('create-level');

        $data = $request->validate([
            'level_type' => ['required', 'integer', 'in:' . implode(',', array_keys($this->types()))],
            'mode' => ['required', 'in:' . LevelBulkImages::BY_NAME . ',' . LevelBulkImages::BY_ORDER],
            'start_level' => ['nullable', 'integer', 'min:1', 'max:' . LevelBulkImages::MAX_LEVEL],
            'files' => ['required', 'array', 'min:1', 'max:20'],
            'files.*' => ['required', 'file', 'image'],
            'positions' => ['nullable', 'array'],
            'positions.*' => ['integer', 'min:0', 'max:' . LevelBulkImages::MAX_LEVEL],
            'create_missing' => ['nullable', 'boolean'],
            'levels_count' => ['required_with:create_missing', 'nullable', 'integer', 'min:1', 'max:' . LevelBulkImages::MAX_LEVEL],
            'first_exp' => ['required_with:create_missing', 'nullable', 'integer', 'min:1'],
            'last_exp' => ['required_with:create_missing', 'nullable', 'integer', 'min:1', 'max:' . LevelCurveService::MAX_LAST_EXP],
        ]);

        $files = [];
        foreach (array_values($request->file('files')) as $i => $file) {
            $files[] = ['file' => $file, 'position' => (int) ($data['positions'][$i] ?? $i)];
        }

        $curve = ! empty($data['create_missing']) ? [
            'levels_count' => (int) $data['levels_count'],
            'first_exp' => (int) $data['first_exp'],
            'last_exp' => (int) $data['last_exp'],
        ] : null;

        try {
            return response()->json(['status' => true, 'files' => $this->bulk->apply((int) $data['level_type'], $data['mode'], (int) ($data['start_level'] ?? 1), $files, $curve)]);
        } catch (ValidationException $e) {
            return response()->json(['status' => false, 'message' => implode(' — ', $e->validator->errors()->all())], 422);
        }
    }

    /** @return array<int, string> the ladders this feature owns, by type */
    private function types(): array
    {
        return [2 => __('Sender level (wealth)'), 1 => __('Receiver level (attraction)')];
    }

    private function allow(string $permission): void
    {
        if (! Admin::user()->can('*')) {
            Permission::check($permission);
        }
    }
}

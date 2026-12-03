<?php

namespace Modules\Levels\Admin\Controllers;

use App\Admin\Controllers\MainController;
use App\Models\Config;
use App\Services\AppConfigService;
use Encore\Admin\Auth\Permission;
use Encore\Admin\Facades\Admin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Modules\Levels\Services\LevelCurveService;

/**
 * The «Level Settings» page of the Levels menu (the last item of the section; not a tab of the general settings): the XP rate of each ladder, and the level-curve generator
 * that fills a ladder's thresholds.
 */
class LevelSettingsController extends MainController
{
    public const EXP_KEYS = [
        'exp_charge_percentage',
    ];

    /** Sent by the page itself, never stored. */
    private const IGNORED_KEYS = ['_token', '_method', '_pjax', 'current_tab', 'inner_tab_type'];

    protected $curveService;

    public function __construct(LevelCurveService $curveService)
    {
        $this->curveService = $curveService;
    }

    /** The page: the XP rates, the XP sources and the level-curve generator. Same permission as its save actions. */
    public function page(\Encore\Admin\Layout\Content $content)
    {
        if (! Admin::user()->can('*')) {
            Permission::check('edit-ovip-settings');
        }

        return $content->title(trans('Level Settings'))->body(view('levels::admin.settings.work'));
    }

    /**
     * Saves the XP rates. A key outside EXP_KEYS (or a protected money key, or a non-scalar value) refuses the whole request with
     * 422 before anything is written or forgotten.
     */
    public function saveExpRates(Request $request)
    {
        if (! Admin::user()->can('*')) {
            Permission::check('edit-ovip-settings');
        }

        $allowed = array_diff(self::EXP_KEYS, \App\Services\Settings\SensitiveKeyGuard::protectedKeys());
        $refused = [];
        foreach ($request->all() as $key => $value) {
            if (in_array($key, self::IGNORED_KEYS, true)) {
                continue;
            }
            if (! in_array($key, $allowed, true) || is_array($value) || is_object($value)) {
                $refused[(string) $key] = __('This setting is not managed by this screen.');
            }
        }
        if ($refused !== []) {
            throw ValidationException::withMessages($refused);
        }

        $rules = [];
        foreach (self::EXP_KEYS as $key) {
            $rules[$key] = ['sometimes', 'required', 'numeric', 'min:0', 'max:1000'];
        }
        Validator::make($request->all(), $rules)->validate();

        $data = $request->except(self::IGNORED_KEYS);
        foreach ($data as $key => $value) {
            Config::updateOrCreate(['name' => $key], ['value' => $value]);
            Cache::forget($key);
        }

        // targeted invalidation: the configs map and the exp snapshot (a full flush wiped every hot cache in production)
        Cache::forget('all_configs');
        if ($data !== []) {
            Cache::forget('exp_percentages');
            $this->rebuildExpPercentages();
        }

        admin_toastr(__('Settings updated successfully!'), 'success');

        return redirect($this->settingsRedirectUrl());
    }

    /** Saves the exp sources table: per source on/off, multiplier, the fixed exp of one occurrence and the daily cap per user. */
    public function saveExpSources(Request $request)
    {
        if (! Admin::user()->can('*')) {
            Permission::check('edit-ovip-settings');
        }

        $known = array_keys(\Modules\Levels\Support\ExpSourceCatalog::adjustable());
        $data = $request->validate([
            'sources' => ['required', 'array'],
            'sources.*.enabled' => ['nullable', 'boolean'],
            'sources.*.multiplier' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'sources.*.fixed_amount' => ['nullable', 'integer', 'min:1'],
            'sources.*.daily_cap' => ['nullable', 'integer', 'min:1'],
        ])['sources'];

        $unknown = array_diff(array_keys($data), $known);
        if ($unknown !== []) {
            throw ValidationException::withMessages(['sources' => __('This setting is not managed by this screen.')]);
        }

        DB::transaction(function () use ($data) {
            foreach ($data as $source => $row) {
                DB::table('f_levels__exp_source_settings')->updateOrInsert(['source' => $source], [
                    'enabled' => ! empty($row['enabled']),
                    'multiplier' => ($row['multiplier'] ?? '') === '' ? null : $row['multiplier'],
                    'fixed_amount' => ($row['fixed_amount'] ?? '') === '' ? null : $row['fixed_amount'],
                    'daily_cap_per_user' => ($row['daily_cap'] ?? '') === '' ? null : $row['daily_cap'],
                    'updated_at' => now(),
                ]);
            }
        });

        admin_toastr(__('Settings updated successfully!'), 'success');

        return redirect($this->settingsRedirectUrl());
    }

    public function curvePreview(Request $request)
    {
        $validated = $this->validateCurveInput($request);

        $curve = $this->curveService->generateToTarget(
            (int) $validated['levels_count'],
            (int) $validated['first_exp'],
            (int) $validated['last_exp'],
        );

        return response()->json([
            'status' => true,
            'curve' => $curve,
            'tail' => $this->tailConflictInfo((int) $validated['level_type'], (int) $validated['levels_count'], $curve),
        ]);
    }

    /**
     * Read-only preview of the failure LevelCurveService::apply() enforces (assertStrictlyAscending): rows above the entered
     * levels_count are kept as they are, and Apply is rejected when the new curve's last value does not stay below the first
     * untouched row. The table name is read off LevelTier so it cannot drift from the service's.
     *
     * @param  array<int,int>  $curve  level => exp, as generateToTarget() returns it
     */
    protected function tailConflictInfo(int $type, int $levelsCount, array $curve): array
    {
        $table = (new \Modules\Levels\Entities\LevelTier())->getTable();

        $existingCount = (int) DB::table($table)->where('type', $type)->count();

        $tailRow = DB::table($table)
            ->where('type', $type)
            ->where('level', '>', $levelsCount)
            ->orderBy('level')
            ->first();

        $lastCurveValue = $curve ? end($curve) : 0;

        return [
            'existing_count' => $existingCount,
            'tail_level' => $tailRow->level ?? null,
            'tail_exp' => $tailRow ? (int) $tailRow->exp : null,
            'last_curve_value' => (int) $lastCurveValue,
            'will_reject' => $tailRow ? ((int) $tailRow->exp <= $lastCurveValue) : false,
        ];
    }

    public function curveApply(Request $request)
    {
        if (! Admin::user()->can('*')) {
            Permission::check('edit-level');
        }

        // generateToTarget() and apply() throw ValidationException on a business-rule violation (overflow, duplicate rows, a curve that
        // outruns the untouched tail); left uncaught a plain form post reloads the page with no message at all
        try {
            $validated = $this->validateCurveInput($request);

            $curve = $this->curveService->generateToTarget(
                (int) $validated['levels_count'],
                (int) $validated['first_exp'],
                (int) $validated['last_exp'],
            );

            $result = $this->curveService->apply((int) $validated['level_type'], $curve);
        } catch (ValidationException $e) {
            admin_toastr(implode(' — ', $e->validator->errors()->all()), 'error');

            return redirect($this->settingsRedirectUrl());
        }

        admin_toastr(__(':updated levels updated, :created levels created.', [
            'updated' => $result['updated'],
            'created' => $result['created'],
        ]), 'success');

        return redirect($this->settingsRedirectUrl());
    }

    protected function validateCurveInput(Request $request): array
    {
        return $request->validate([
            'level_type' => 'required|integer|in:1,2,5',
            'levels_count' => 'required|integer|min:1|max:500',
            'first_exp' => 'required|integer|min:1',
            'last_exp' => 'required|integer|min:1|max:' . LevelCurveService::MAX_LAST_EXP,
        ]);
    }

    protected function rebuildExpPercentages(): void
    {
        $collection = AppConfigService::getConfFromKey(self::EXP_KEYS);
        $values = [];
        foreach (self::EXP_KEYS as $key) {
            $config = $collection->where('name', $key)->first();
            $values[$key] = $config ? (float) $config->value : 1.0;
        }
        Cache::put('exp_percentages', $values, now()->addMinutes(60));
    }

    private function settingsRedirectUrl(): string
    {
        return url(config('admin.route.prefix') . '/level-settings');
    }
}

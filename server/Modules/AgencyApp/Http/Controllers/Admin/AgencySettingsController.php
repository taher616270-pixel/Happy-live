<?php

namespace Modules\AgencyApp\Http\Controllers\Admin;

use App\Models\Config;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Layout\Content;
use Encore\Admin\Auth\Permission;
use Illuminate\Http\Request;
use App\Admin\Controllers\MainController;

class AgencySettingsController extends MainController
{

    public $permission_name = 'agency-settings';
    /**
     * Title for current resource.
     *
     * @var string
     */
    protected $title = 'Agency settings';

    /** the global earnings-transfer switch (the stored settings key keeps its old name: rows exist in every database) */
    public function transferSalary(Request $request)
    {
        // a global money switch like stop_charge: platform administrators only
        if (! Admin::user()->can('*')) {
            abort(403);
        }

        // An admin tab opened before the rename still posts the old field name, and the 308 carries the body to this URI: accept both. When
        // neither is present there is nothing to apply, and guessing 'off' would open transfers for everybody, so refuse and change nothing.
        $flag = $request->input('earnings_transfer_enabled', $request->input('transfer_salary')); // legacy-alias: the old field name
        if ($flag === null) {
            return response()->json(['message' => 'earnings_transfer_enabled is required'], 422);
        }

        settings()->set('transfer_salary', $flag == 'true' ? '1' : '0');
    }

    public function index(Content $content)
    {
        if (!Admin::user()->can('*')) {
            Permission::check('browse-' . $this->permission_name);
        }

        $tab = request('firsttab');

        // The agency's own settings only (owner 11-16): everything the target is priced, measured or settled with lives on the target page
        // (agency-target-settings), one feature, one page.
        $leaveMode = \Modules\AgencyApp\Support\AgencyLeaveSettings::mode();

        $vars = compact('leaveMode', 'tab');

        // the application forms tab: the forms add-on answers; without it there is no tab (null)
        $submissionForms = null;
        if (Admin::user()->can('*') || Admin::user()->can('browse-templates-form')) {
            $submissionForms = \App\Support\FeatureCalls::call('forms.submission_templates', null);
        }

        return parent::index(
            $content->title(__('Agency settings'))
                ->view('agencyapp::agency_settings', array_merge($vars, [
                    'submissionForms' => $submissionForms,
                ]))
        );
    }

    public function badges()
    {
        $lang = app()->getLocale();

        $types = [
            'host'         => 1,
            'agency_owner' => 2,
            'shipping'     => 3,
            'bd'           => 4,
        ];

        $suffixes = ['badge', 'intro', 'frame'];
        $configNames = [];

        // Collect all config names needed (localized and English fallback)
        foreach ($types as $type => $id) {
            foreach ($suffixes as $suffix) {
                $localizedName = $suffix === 'badge' ? "{$lang}_{$type}" : "{$lang}_{$type}_{$suffix}";
                $englishName   = $suffix === 'badge' ? "en_{$type}"   : "en_{$type}_{$suffix}";

                $configNames[] = $localizedName;
                $configNames[] = $englishName;
            }
        }

        // Fetch all needed configs in a single query
        $configs = Config::whereIn('name', $configNames)->pluck('value', 'name');

        // Build the final response data
        $data = [];
        foreach ($types as $type => $id) {
            $images = [];

            foreach ($suffixes as $suffix) {
                $localizedName = $suffix === 'badge' ? "{$lang}_{$type}" : "{$lang}_{$type}_{$suffix}";
                $englishName   = $suffix === 'badge' ? "en_{$type}"       : "en_{$type}_{$suffix}";

                $images["image_{$suffix}"] = $configs[$localizedName] ?? $configs[$englishName] ?? null;
            }

            $data[] = array_merge(['type' => $id], $images);
        }

        return response([
            'status' => 'success',
            'data' => $data,
        ]);
    }
}

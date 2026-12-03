<?php

namespace Modules\Events\Http\Controllers\web;

use App\Admin\Controllers\MainController;
use App\Services\AppFeatureService;
use Encore\Admin\Layout\Content;
use Modules\Events\Support\EventReportTabs;

class EventReportController extends MainController
{
    public $permission_name = 'event_report';
    public function __construct()
    {
        (new AppFeatureService)->validateStatusEnable("event_report");
    }

    public function index(Content $content)
    {
        return parent::index($content
            ->title(trans('reports'))
            ->description(__(request('desc') ?: 'users'))
            ->row(function ($row) {
                $row->column(2, view('events::event-reports'));
                $row->column(10, $this->grid());
            }));
    }

    /**
     * Grid dispatch is driven by ?name=, so the value is attacker-controlled.
     * The tabs registered in EventReportTabs (by the event add-ons) are the ONLY thing that keeps it from reaching inherited methods:
     * a name is looked up in that list and never called as a method.
     *
     * Do not relax this into method_exists(): that lets ?name=response,
     * ?name=title, ?name=getMiddleware and ?name=grid (unbounded self-recursion
     * until memory_limit is exhausted - kills an Octane worker) through.
     *
     * !! Most importantly it blocks ?name=store. HasResourceActions::store()
     * runs $this->form()->store(), and EnforceResourcePermission binds the
     * 'create-' check to the ROUTE action, not to the method. Reaching store()
     * from inside index() therefore bypasses the permission gate entirely.
     * Today that only fatals because this controller has no form(). The day
     * someone adds a form() here, this allowlist is the only thing standing
     * between a GET request and an unauthorised create. Keep it strict.
     *
     * Strict in_array(): exact match only, so casing differences (PHP method
     * names are case-insensitive) and non-string input (?name[]=) are rejected.
     * Laravel has already percent-decoded the value, so the comparison runs on
     * the decoded form.
     */
    protected function grid()
    {
        $name = request('name');
        if ($name === null || $name === '') {
            $name = EventReportTabs::first();
        }

        // is_string() first: ?name[]=users arrives as an array, and an
        // array reaching $this->{...}() is a fatal, not a 404. Malformed
        // input is refused outright rather than quietly served the
        // default, so probing shows up as 404s instead of blending in.
        abort_unless(is_string($name) && in_array($name, EventReportTabs::names(), true), 404);

        $grid = EventReportTabs::grid($name, $this->permission_name);
        $grid->disableexport();
        $grid->disableActions();
        $grid->disableCreateButton();
        return $grid;
    }
}

<?php

namespace Modules\Music\Http\Controllers\web;

use App\Admin\Controllers\Concerns\DeletesStoredMedia;
use App\Admin\Controllers\MainController;
use Modules\Music\Entities\Music;
use Encore\Admin\Auth\Permission;
use Encore\Admin\Grid;
use Encore\Admin\Layout\Content;
use Illuminate\Support\Facades\DB;

/**
 * Moderation surface for the music users upload from the app.
 *
 * Owner 2026-09-05: POST /api/v1/music/create accepts an upload from any
 * authenticated user and MusicController@index hands the whole `music` table
 * back to every client — with no admin screen anywhere in the panel to see
 * what was uploaded, by whom, or to take it down. This page is that screen.
 *
 * Read side is list-only on purpose: there is no create/edit/show form and no
 * route for one. An operator does not author a user's music, they review it
 * and remove it.
 *
 * Removal is a REAL removal (owner's hard condition): destroy() deletes the
 * row AND the stored object (audio + cover) from the media disk inside one
 * transaction, so the file stops resolving as well as stopping being listed.
 * Because the app's read path is Music::with('user')->get() with no filter,
 * dropping the row is immediately visible on the next /api/v1/music/all — no
 * hidden/soft-delete column to also teach the API about.
 */
class UserMusicController extends MainController
{
    use DeletesStoredMedia;

    protected $title = 'User Music';

    public $permission_name = 'user-music';

    public function index(Content $content)
    {
        return parent::index($content
            ->title(__('User Music'))
            ->description(__('Music uploaded from the app'))
            ->body($this->grid()));
    }

    protected function grid()
    {
        $grid = new Grid(new Music());

        // user:id,name,uid keeps the page off the users table's wide row —
        // this grid is read by moderators on a table that only grows.
        $grid->model()
            ->with(['user' => fn ($q) => $q->select('id', 'name', 'uid')])
            ->orderByDesc('id');

        $grid->filter(function (Grid\Filter $filter) {
            $filter->expand();
            $filter->disableIdFilter();

            $filter->column(1 / 2, function ($filter) {
                $filter->like('name', __('Track name'));
                $filter->equal('user_id', __('Uploader ID'));
            });

            $filter->column(1 / 2, function ($filter) {
                // Uploader lookup by the public id the operator actually has
                // in front of them (a report names a uid, not a row id).
                $filter->where(function ($query) {
                    $keyword = trim((string) $this->input);
                    $query->whereHas('user', function ($q) use ($keyword) {
                        $q->where('uid', 'like', "%{$keyword}%")
                            ->orWhere('name', 'like', "%{$keyword}%");
                    });
                }, __('Uploader name or UID'), 'uploader');

                $filter->between('created_at', __('Uploaded at'))->datetime();
            });
        });

        $grid->column('id', __('Id'));

        $grid->column('name', __('Track name'))->display(function ($value) {
            // Legacy rows (uploaded before the name column) fall back to the
            // storage filename, matching MusicResource's own fallback.
            return $value ?: basename((string) $this->url);
        });

        $grid->column('user_id', __('Uploaded by'))->display(function () {
            if (! $this->user) {
                return '<span class="text-muted">' . e(__('Deleted user')) . '</span>';
            }

            return sprintf(
                '<a href="%s">%s</a><br><small class="text-muted">%s</small>',
                e(url('admin/users/' . $this->user->id)),
                e($this->user->name ?? ''),
                e($this->user->uid ?? '')
            );
        });

        $grid->column('url', __('Audio'))->display(function ($value) {
            $src = getImagePath($value);

            if (! $src) {
                return '<span class="text-muted">—</span>';
            }

            return '<audio controls preload="none" style="height:32px;max-width:220px">'
                . '<source src="' . e($src) . '"></audio>';
        });

        $grid->column('created_at', __('Uploaded at'));

        $grid->disableCreateButton();
        $grid->actions(function ($actions) {
            $actions->disableEdit();
            $actions->disableView();
        });

        $this->extendGrid($grid);

        return $grid;
    }

    /**
     * Remove uploaded music for good: the row and the objects it points at.
     *
     * Encore's grid sends a single id from the row action and a comma-joined
     * list from the batch selector, so both shapes are handled here rather
     * than only the one the happy path exercises.
     */
    public function destroy($id)
    {
        Permission::check('delete-' . $this->permission_name);

        $ids = collect(explode(',', (string) $id))
            ->map(fn ($value) => (int) trim($value))
            ->filter()
            ->unique()
            ->all();

        if ($ids === []) {
            return response()->json([
                'status'  => false,
                'message' => trans('admin.delete_failed'),
            ]);
        }

        $objects = [];

        DB::transaction(function () use ($ids, &$objects) {
            $rows = Music::whereIn('id', $ids)->lockForUpdate()->get();

            foreach ($rows as $row) {
                $objects[] = $row->url;
                $objects[] = $row->image;
            }

            Music::whereIn('id', $rows->pluck('id')->all())->delete();
        });

        // Files go after the commit: a rolled-back transaction must not leave
        // the row alive with its audio already gone.
        $this->deleteStoredObjects($objects);

        // Same envelope Encore's Form::destroy returns, because the grid's
        // delete button is what reads it ({status, message}).
        return response()->json([
            'status'  => true,
            'message' => trans('admin.delete_succeeded'),
        ]);
    }
}

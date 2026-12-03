<?php

namespace Modules\Moment\Http\Controllers\web;

use App\Admin\Grid\KitCell;
use Encore\Admin\Form;
use Encore\Admin\Grid;
use App\Support\FeatureCalls;
use Modules\Moment\Entities\MomentCommint;
use Modules\Moment\Entities\MomentGallery;
use Modules\Moment\Entities\MomentUserGift;
use Encore\Admin\Auth\Permission;
use Encore\Admin\Facades\Admin;
use App\Helpers\Common;
use Encore\Admin\Layout\Content;
use Illuminate\Support\Facades\DB;
use Modules\Moment\Entities\Moment;
use App\Admin\Controllers\MainController;
use App\Admin\Controllers\Concerns\DeletesStoredMedia;

class MomentController extends MainController
{
    use DeletesStoredMedia;

    /**
     * Title for current resource.
     *
     * @var string
     */
    protected $title = 'Moments';

    public $permission_name = 'moment';
    /**
     * Make a grid builder.
     *
     * @return Content
     */
    public function index(Content $content)
    {
        return parent::index($content
            ->title(__($this->title))
            ->row(function ($row) {
                $row->column(12, $this->grid());
            }));
    }
    protected function grid()
    {
        $grid = new Grid(new Moment());
        $countryID = Common::filteredAreaIds();
        $grid->filter(function (Grid\Filter $filter) {
            $filter->expand();
            $filter->disableIdFilter();
            $filter->column('1/2', function ($filter) {
                $filter->where(function ($query) {
                    $input = $this->input;

                    $query->whereHas('user', function ($query) use ($input) {
                        $query->where('name', 'like', "%$input%")
                            ->orWhere('uid', 'like', "%$input%");
                    });
                }, __('User'))->placeholder(__('Search by name or ID'));
            });
        });

        $grid->model()->when($countryID, function ($query) use ($countryID) {
            $query->where(function ($q) use ($countryID) {
                $q->whereHas('user', function ($subQuery) use ($countryID) {
                    $subQuery->whereIn('country_id', $countryID);
                });
            });
        })->with(['user.profile', 'images'])->withCount(['likes', 'comments'])->orderByDesc('created_at');

        $grid->column('description', __('Description'))->display(fn ($description) => \Modules\Moment\Admin\DescriptionCell::html($description));

        $grid->column('user.name', __('User'))->display(fn () => \Illuminate\Support\Facades\Blade::render(
            '<x-panel.user-cell :user="$u" :href="$href" :uid="$uid" />',
            ['u' => $this->user, 'uid' => $this->user?->uid, 'href' => admin_url('users/' . $this->user_id)]
        ));

        $grid->column('comment_num', __('status'))->display(function () {
            $likeCount = (int) $this->likes_count;
            $commentCount = (int) $this->comments_count;
            return KitCell::tally([
                ['icon' => 'fa fa-thumbs-up', 'count' => $likeCount, 'tone' => 'neutral', 'title' => __('moments::admin.likes')],
                ['icon' => 'fa fa-comment', 'count' => $commentCount, 'tone' => 'neutral', 'title' => __('moments::admin.comments')],
            ]);
        });

        $grid->column('created_at', __('Created at'))->sortable()->diffForHumans();

        $grid->column('img', __('Image'))->display(function () {
            $images = $this->images;
            if ($images->isEmpty()) {
                return '<span class="pnl-text-muted">' . e(__('No Image')) . '</span>';
            }
            $more = $images->count() - 1;

            return \App\Admin\Support\GridImage::product(getDriverUrl() . '/' . $images->first()->image, $this->id, \App\Admin\Support\GridImage::KIND_IMAGE)
                . ($more > 0 ? \Illuminate\Support\Facades\Blade::render('<x-panel.badge tone="neutral">+{{ $n }}</x-panel.badge>', ['n' => $more]) : '');
        });

        $grid->disableCreateButton();
        $this->extendGrid($grid);
        return $grid;
    }

    /** One moment for the moderator: the post, its pictures, who liked it, the comments (each can be removed) and, when the gifts are there, the gifts. */
    public function show($id, Content $content)
    {
        Permission::check('show-' . $this->permission_name);

        $moment = Moment::with(['user', 'images', 'likes.user', 'comments.user'])->findOrFail($id);
        $gifts = $this->giftRows($moment->id);

        return $content
            ->title(__('Moment'))
            ->body(view('moment::admin.show', [
                'moment' => $moment,
                'gifts' => $gifts,
                'canDelete' => Admin::user()->can('*') || Admin::user()->can('delete-' . $this->permission_name),
            ]));
    }

    /** The gifts sent on a moment, with the name and picture the gifts' catalogue gives; null when there is no catalogue. */
    public function giftRows(int $momentId): ?\Illuminate\Support\Collection
    {
        $rows = MomentUserGift::where('moment_id', $momentId)->with('user:id,uid,name')->orderByDesc('created_at')->get();
        $cards = FeatureCalls::call('gift_catalogue.find_many', null, $rows->pluck('gift_id'));
        if ($cards === null) {
            return null;
        }

        return $rows->filter(fn ($row) => $cards->has((int) $row->gift_id))->map(function ($row) use ($cards) {
            $card = $cards[(int) $row->gift_id];
            $row->setAttribute('gift_name', $card->e_name ?: $card->name);
            $row->setAttribute('gift_img', $card->img);
            $row->setAttribute('gift_value', $card->price);

            return $row;
        })->values();
    }

    /** Removes one comment of a moment (a moderator's action; POST with the token). */
    public function destroyComment($momentId, $commentId)
    {
        // 403, not Permission::check(): that one exits the process inside Pjax
        $actor = Admin::user();
        abort_unless($actor && ($actor->can('*') || $actor->can('delete-' . $this->permission_name)), 403, trans('admin.deny'));

        MomentCommint::where('moment_id', (int) $momentId)->where('id', (int) $commentId)->delete();

        return redirect(admin_url('moments/' . (int) $momentId))->with('toastr', ['type' => 'success', 'message' => trans('admin.delete_succeeded')]);
    }

    /**
     * Make a form builder.
     *
     * @return Form
     */
    protected function form()
    {
        $form = new Form(new Moment());
        $this->disableFormTools($form);

        $form->number('user_id', __('User id'));
        $form->text('description', __('Description'));
        // $form->number('comment_num', __('Comment num'));
        // $form->number('like_num', __('Like num'));
        $form->image('img', __('Img'));

        return $form;
    }

    /**
     * Remove the moment for good: the row, its gallery rows, and the images.
     *
     * The same gap the reels page had. Encore's inherited destroy() deletes the
     * `moment` row and lets the FK cascade take `moment_galleries` with it, but
     * the uploaded images stay on the media disk — so a post an operator took
     * down for its content was still being served at its original URL.
     *
     * Every path here is server-generated by Common::upload(), which names the
     * object from a sha256 of random bytes, so an image cannot be shared with
     * another moment; measured on the demo, neither `moment.img` nor
     * `moment_galleries.image` repeats a value anywhere, and no moment's `img`
     * appears in another moment's gallery.
     *
     * Gallery rows are deleted explicitly rather than left to the cascade: the
     * paths have to be read inside the same locked transaction that removes
     * them, and doing both here keeps the two from drifting apart.
     */
    public function destroy($id)
    {
        Permission::check('delete-' . $this->permission_name);

        // Encore sends a single id from the row action and a comma-joined list
        // from the batch selector; both shapes reach this action.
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
            $moments = Moment::whereIn('id', $ids)->lockForUpdate()->get();

            if ($moments->isEmpty()) {
                return;
            }

            $momentIds = $moments->pluck('id')->all();

            $objects = array_merge(
                $moments->pluck('img')->all(),
                MomentGallery::whereIn('moment_id', $momentIds)->pluck('image')->all()
            );

            MomentGallery::whereIn('moment_id', $momentIds)->delete();
            Moment::whereIn('id', $momentIds)->delete();
        });

        // After the commit: a rolled-back delete that had already unlinked the
        // images would leave live rows pointing at nothing.
        $this->deleteStoredObjects($objects);

        return response()->json([
            'status'  => true,
            'message' => trans('admin.delete_succeeded'),
        ]);
    }

    public function momentGallery(Content $content, $id)
    {
        $galleries = MomentGallery::where('moment_id', $id)->get();
        return $content
            ->header(__('images'))
            ->description('')

            ->body(view('moment::gallery', compact('galleries')));
    }
}

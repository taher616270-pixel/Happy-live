<?php

namespace Modules\Moment\Admin;

use App\Admin\Grid\KitCell;
use App\Admin\Support\ProfileTabs;
use App\Models\User;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Grid;
use Illuminate\Http\Request;
use Modules\Moment\Entities\Moment;

/**
 * The "moments" tab of the panel's user profile: the user's posts with their likes, comments and pictures. The moments
 * feature owns it and registers it with the base profile tabs (the base profile does not name moments).
 */
class UserMomentsTab
{
    public const KEY = 'moments';

    public static function register(): void
    {
        ProfileTabs::register(
            self::KEY,
            'moments',
            'moments',
            fn (User $user, Request $request) => self::grid($user->id)->render(),
            'browse-moment',
            40,
        );
        // the free-users screen (its Encore tab widget) lists the moments right after the reals; the base no longer draws either
        ProfileTabs::register(
            self::KEY,
            'moments',
            'moments',
            fn (User $user, Request $request) => self::grid($user->id)->render(),
            null,
            2,
            ['free-users'],
        );
    }

    public static function grid($userId): Grid
    {
        $grid = new Grid(new Moment());

        // Filter the Moment records by the given user ID
        $grid->model()->with(['likes', 'comments', 'images'])->where('user_id', $userId)->orderByDesc('created_at');

        // Display description with modal
        $grid->column('description', __('Description'))->display(fn ($description) => \Modules\Moment\Admin\DescriptionCell::html($description));

        // Display comments and likes
        $grid->column('comment_num', __('Status'))->display(function () {
            $likeCount = count(@$this->likes);
            $commentCount = count(@$this->comments);
            return KitCell::tally([
                ['icon' => 'fa fa-thumbs-up', 'count' => $likeCount, 'tone' => 'neutral', 'title' => __('moments::admin.likes')],
                ['icon' => 'fa fa-comment', 'count' => $commentCount, 'tone' => 'neutral', 'title' => __('moments::admin.comments')],
            ]);
        });

        // Display creation date
        $grid->column('created_at', __('Created at'))->sortable()->diffForHumans();

        // Display images
        $grid->column('img', __('Image'))->display(function () {
            $id = $this->id;
            $galleries = $this->images;

            if ($galleries->isEmpty()) {
                return 'No Image';
            }

            // thumbnails that open full size in the kit lightbox
            $html = '<div class="pnl-thumbs">';
            foreach ($galleries as $image) {
                $html .= \Illuminate\Support\Facades\Blade::render('<x-panel.evidence-thumb :img="$img" :size="80" />', ['img' => $image->image]);
            }
            $html .= '</div>';

            return $html;
        });
        $grid->disableCreateButton();
        $grid->actions(function ($actions) {
            $actions->disableEdit();
        });
        $grid->disableExport();
        $grid->disableFilter();

        return $grid;
    }
}

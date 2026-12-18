<?php

namespace App\Admin\Controllers\Concerns;

use App\Admin\Grid\KitCell;
use Carbon\Carbon;
use Encore\Admin\Form;
use Encore\Admin\Grid;
use Encore\Admin\Layout\Content;
use Encore\Admin\Show;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Str;

/**
 * The notification list every panel shows ("Show more" on the bell), written
 * once. What differs per panel is the hooks below:
 *
 *   notificationModel()          which table's rows are listed
 *   scopeNotificationGrid()      the scope boundary (a scoped portal pins
 *                                super_admin_id; the platform admin sees all)
 *   notificationLinkEnum()       how a stored preview_url becomes a real link
 *   notificationMessageText()    how a stored message reads (a scoped portal
 *                                fills :name / :id / :credits into it)
 *   notificationRowActions()     whether the grid keeps its per-row actions
 *
 * tests/Feature/Portal/NotificationScreensCharacterizationTest pins what both
 * screens render against the two copies as they were.
 */
trait NotificationScreenTrait
{
    abstract protected function notificationModel(): Model;

    /** @return class-string<\BackedEnum> */
    abstract protected function notificationLinkEnum(): string;

    protected function scopeNotificationGrid(Grid $grid): void
    {
    }

    /** the same scope boundary as scopeNotificationGrid(), for a single-record lookup (detail) */
    protected function scopeNotificationQuery(\Illuminate\Database\Eloquent\Builder $query): void
    {
    }

    /** @param array<string, mixed>|null $data the row's decoded data column */
    protected function notificationMessageText(string $message, ?array $data): string
    {
        return $message;
    }

    protected function notificationRowActions(): bool
    {
        return false;
    }

    /** the page of one notification, when the portal has one: the title in the list links to it */
    protected function notificationShowUrl(mixed $id): ?string
    {
        return null;
    }

    /**
     * Index interface.
     *
     * @param Content $content
     * @return Content
     */
    public function index(Content $content)
    {
        return $content
            ->header(__('Notifications'))
            ->description(trans('admin.list'))
            ->body($this->grid());
    }

    /**
     * Show interface.
     *
     * @param mixed $id
     * @param Content $content
     * @return Content
     */
    public function show($id, Content $content)
    {
        return $content
            ->header(__('Notifications'))
            ->description(trans('admin.detail'))
            ->body($this->detail($id));
    }

    /**
     * Edit interface.
     *
     * @param mixed $id
     * @param Content $content
     * @return Content
     */
    public function edit($id, Content $content)
    {
        return $content
            ->header(__('Notifications'))
            ->description(trans('admin.edit'))
            ->body($this->form()->edit($id));
    }

    /**
     * Create interface.
     *
     * @param Content $content
     * @return Content
     */
    public function create(Content $content)
    {
        return $content
            ->header(__('Notifications'))
            ->description(trans('admin.create'))
            ->body($this->form());
    }

    /**
     * Make a grid builder.
     *
     * @return Grid
     */
    protected function grid()
    {
        $grid = new Grid($this->notificationModel());

        $this->scopeNotificationGrid($grid);

        $grid->model()->when(request('from_date') && request('to_date'), function ($query,) {

            $start = \App\Support\Boundaries::startOfDate(convertArabicToEnglishNumbers(request('from_date')));
            $end   = \App\Support\Boundaries::window('day', \App\Support\Boundaries::startOfDate(convertArabicToEnglishNumbers(request('to_date'))))[1];
            $query->whereBetween('created_at', [$start, $end]);
        });
        $grid->column('id', __('ID'))->sortable();

        $showUrl = fn (mixed $id): ?string => $this->notificationShowUrl($id);

        $grid->column('title', __('Title'))->display(function ($title) use ($showUrl) {
            $url = $showUrl($this->id);

            $text = e(__($title));
            $text = $this->is_read ? $text : '<b>' . $text . '</b>';

            return $url === null ? $text : '<a href="' . e($url) . '">' . $text . '</a>';
        });

        // The display closure is bound to the row, so the controller's hook is captured here.
        $messageText = fn (string $message, ?array $data): string => $this->notificationMessageText($message, $data);

        $grid->column('message', __('Message'))->display(function ($message) use ($messageText) {
            $data = is_array($this->data) ? $this->data : json_decode((string) $this->data, true);

            return e(Str::limit($messageText((string) $message, is_array($data) ? $data : null), 60));
        });

        $linkEnum = $this->notificationLinkEnum();

        $grid->column('data', __('Details'))->display(function ($data) use ($linkEnum) {
            if (is_string($data)) {
                $data = json_decode($data, true);
            }
            if (!$data || !is_array($data)) {
                return '-';
            }

            $previewUrl = $data['preview_url'] ?? null;
            if (! $previewUrl) {
                return '-';
            }
            try {
                $enum = $linkEnum::tryFrom($previewUrl);
                if ($enum) {
                    $previewUrl = $enum->url($data);
                }
            } catch (\Throwable $e) {
            }

            return KitCell::link((string) $previewUrl, __('View'), 'fa fa-external-link', true);
        });

        $grid->column('is_read', __('Status'))->display(fn ($read) => $read ? KitCell::badge(__('Read'), 'neutral') : KitCell::badge(__('Unread'), 'accent', true));
        $grid->column('created_at', __('Created at'))->display(function ($date) {
            $carbonDate = Carbon::parse($date);
            $locale = App::getLocale();
            $carbonDate->locale($locale);
            return $carbonDate->translatedFormat('d F Y H:i');
        });
        $grid->filter(function ($filter) {
            $filter->expand();
            $filter->disableIdFilter();
            $filter->column(1 / 2, function ($filter) {
                $filter->where(function ($query) {}, __('From Date'), 'from_date')->date()->default(convertArabicToEnglishNumbers(request('from_date')));
            });

            $filter->column(1 / 2, function ($filter) {
                $filter->where(function ($query) {}, __('To Date'), 'to_date')->date()->default(convertArabicToEnglishNumbers(request('to_date')));
            });
            $filter->column(1 / 2, function ($filter) {
                $filter->like('title', __('Title'));
            });
            $filter->column(1 / 2, function ($filter) {
                $filter->equal('is_read', __('Read'))->select([
                    1 => __('Yes'),
                    0 => __('No'),
                ]);
            });
        });

        $grid->disableCreateButton();
        $grid->disableRowSelector();

        if (! $this->notificationRowActions()) {
            $grid->disableActions();
        }

        return $grid;
    }

    /**
     * Make a show builder.
     *
     * @param mixed $id
     * @return Show
     */
    protected function detail($id)
    {
        $query = $this->notificationModel()->newQuery();
        $this->scopeNotificationQuery($query);

        $show = new Show($query->findOrFail($id));

        $show->field('id', __('ID'));
        $show->field('type', __('Type'));
        $show->field('title', __('Title'));
        $show->field('message', __('Message'));
        $show->field('data', __('Data'))->unescape()->as(function ($val) {
            $data = is_string($val) ? json_decode($val, true) : $val;
            if (!$data) return '-';

            return KitCell::details(is_array($data) ? $data : ['' => $data]);
        });

        $show->field('is_read', __('Is Read'))->as(fn($v) => $v ? __('Yes') : __('No'));
        $show->field('admin_id', __('Admin ID'));
        $show->field('read_at', __('Read At'));
        $show->field('created_at', __('Created At'));
        $show->field('updated_at', __('Updated At'));

        return $show;
    }

    /**
     * Make a form builder.
     *
     * @return Form
     */
    protected function form()
    {
        return new Form($this->notificationModel());
    }
}

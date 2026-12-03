<?php

namespace Modules\Banners\Admin\Controllers;

use App\Admin\Controllers\MainController;
use App\Admin\Support\GridImage;
use App\Helpers\Common;
use App\Support\BannerEventTargets;
use Carbon\Carbon;
use Encore\Admin\Auth\Permission;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Form;
use Encore\Admin\Grid;
use Encore\Admin\Layout\Content;
use Encore\Admin\Show;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Modules\Banners\Admin\Support\BannerDuration;
use Modules\Banners\Entities\HomeCarousel;
use Modules\Banners\Entities\HomeCarouselDisplay;
use Modules\Banners\Services\BannerLinks;
use Modules\Banners\Support\Placements;

class HomeCarouselController extends MainController
{
    // No `use HasResourceActions` here: re-declaring update()/destroy() inside the class shadows MainController's, which carry the
    // edit-/delete- permission check (#462). The inherited ones are the ones this screen runs.
    public $permission_name = 'banner';

    public function store()
    {
        Permission::check('create-' . $this->permission_name);

        return parent::store();
    }

    public function index(Content $content)
    {
        return parent::index($content->title(trans('Home Carousels'))->body($this->grid()));
    }

    public function show($id, Content $content)
    {
        return parent::show($id, $content->title(trans('HomeCarousel'))->body($this->detail($id)));
    }

    public function edit($id, Content $content)
    {
        return parent::edit($id, $content->title(trans('HomeCarousel'))->body($this->form()->edit($id)));
    }

    public function create(Content $content)
    {
        return parent::create($content->title(trans('HomeCarousel'))->body($this->form()));
    }

    protected function grid(): Grid
    {
        $grid = new Grid(new HomeCarousel);
        $grid->model()->with('displays');

        $grid->id(__('ID'));

        $grid->column('img', __('Banner'))->display(function ($img) {
            $url = $img ? getImagePath($img) : null;

            return $url ? GridImage::product($url, $this->id, GridImage::KIND_IMAGE, GridImage::SIZE_LG) : \App\Admin\Grid\KitCell::trunc(null);
        });

        foreach (Placements::labels() as $type => $label) {
            $grid->column('display_' . $type, $label)->display(function () use ($type) {
                [$on, $remaining] = HomeCarouselController::placementState($this->displays->firstWhere('display_type', $type));

                return view('banners::placementCell', [
                    'carouselId' => $this->id,
                    'type' => $type,
                    'displayId' => $this->displays->firstWhere('display_type', $type)?->id ?? 0,
                    'on' => $on,
                    'remaining' => $remaining,
                ])->render();
            });
        }

        $grid->tools(function ($tools) {
            $tools->append(view('banners::scriptConfig', ['id' => 'banners-switch-config', 'url' => admin_url('home-carousel-display-toggle'), 'translations' => ['error' => __('Something went wrong')]])->render());
        });

        $grid->column('enable', __('Banner enabled'))->switch();
        $grid->column('sort', __('sort'))->editable();

        return $grid;
    }

    /**
     * Whether a placement is on right now, and the time it has left ('∞' for one with no end, 0 for none or an ended one).
     *
     * @return array{0: bool, 1: string|int}
     */
    public static function placementState(?HomeCarouselDisplay $display): array
    {
        if (! $display) {
            return [false, 0];
        }

        $enabled = (int) $display->status === 1;

        if ($display->end_at && (float) $display->duration !== 0.0) {
            $end = Carbon::parse($display->end_at);
            $remaining = $end->isFuture() ? $end->diffForHumans(now(), ['parts' => 2, 'short' => true, 'syntax' => Carbon::DIFF_ABSOLUTE]) : 0;

            return [$enabled && $end->isFuture(), $remaining];
        }

        return [$enabled, (float) $display->duration === 0.0 ? '∞' : 0];
    }

    public function toggleStatus(Request $request)
    {
        // a display switch changes what the app shows: the same edit- permission as editing the banner (#462)
        Permission::check('edit-' . $this->permission_name);

        $data = $request->validate([
            'home_carousel_id' => 'required|exists:home_carousels,id',
            'display_type' => 'required|string|in:' . implode(',', Placements::ids()),
            'status' => 'required|boolean',
        ]);

        $carousel = HomeCarousel::findOrFail($data['home_carousel_id']);
        $running = in_array($data['display_type'], $carousel->paidRunningPlacements(), true);

        // a placement a country paid for and that is still running stays on until its time is over
        if (! $data['status'] && $running) {
            return response()->json([
                'success' => false,
                'message' => __('A country paid for :placements and it is still running: it cannot be switched off.', ['placements' => Placements::labels()[$data['display_type']] ?? $data['display_type']]),
            ], 422);
        }

        $display = HomeCarouselDisplay::firstOrNew([
            'home_carousel_id' => $carousel->id,
            'display_type' => $data['display_type'],
        ]);

        if ($data['status'] && $running) {
            // switching a paid placement on only switches it on: its time is what the country paid for, never the banner's own duration
            $display->status = 1;
        } elseif ($data['status']) {
            // the duration column is a decimal: it reads back as text, and Carbon takes a number
            $duration = (int) ($carousel->input ?? 1);
            // a carousel saved without a duration (0) has no expiry, as its placements do on create
            $unit = $duration === 0 ? 'lifetime' : Placements::unitOf($carousel->form);
            // lifetime = no expiry: end_at stays NULL (the API treats null/0 as always-on); stamping now() made the row instantly "expired"
            $endAt = Placements::endAt($unit, $duration);
            $duration = $unit === 'lifetime' ? 0 : $duration;

            if ($endAt !== null && $endAt->greaterThan(Carbon::create(2038, 1, 19, 3, 14, 7))) {
                return response()->json([
                    'success' => false,
                    'message' => __('Duration is too large. Maximum allowed date is 19-01-2038.'),
                ], 422);
            }

            $display->status = 1;
            // a lifetime row (end_at NULL) is never re-stamped; a real expiry is refreshed only once it has passed
            if (! $display->exists || ($display->end_at !== null && Carbon::parse($display->end_at)->isPast())) {
                $display->end_at = $endAt;
            }
            $display->duration_unit = $unit;
            $display->duration = $duration;
        } elseif ($display->exists) {
            $display->status = 0;
        }

        $display->save();

        $this->publish();

        return response()->json([
            'success' => true,
            'message' => __('Submission status updated successfully!'),
            'display_id' => $display->id,
        ]);
    }

    protected function detail($id): Show
    {
        $show = new Show(HomeCarousel::findOrFail($id));

        $show->field('id', __('ID'));
        $show->field('img', __('Banner'))->as(fn ($img) => $img ? getImagePath($img) : null)->image('', 300);
        $show->field('type', trans('type'));
        $show->field('url', trans('url'));
        $show->field('sort', __('sort'));
        $show->field('enable', __('Banner enabled'))->as(fn ($on) => $on ? __('Active') : __('Inactive'));

        return $show;
    }

    protected function form(): Form
    {
        $form = new Form(new HomeCarousel);

        $this->disableFormTools($form);
        $form->number('sort', __('sort'));
        $form->imagePath('img', trans('img'))->required();
        $this->addTimeSettings($form);
        $this->addContentType($form);
        $this->addDisplayLocations($form);

        $form->editing(fn (Form $form) => $form->model()->append(['display_at', 'country_ids']));

        // Form::destroy removes the image files BEFORE it deletes the row, so a delete the model refuses afterwards would still lose the
        // image of a banner that stays: the refusal is taken first, for every id of the request, and nothing is deleted if one is refused
        $form->deleting(function (Form $form, $ids) {
            $why = HomeCarousel::refusalToDeleteAny((string) $ids);

            return $why === null ? null : response()->json(['status' => false, 'message' => $why], 422);
        });

        // a placement a country paid for and that is still running cannot be taken off the banner by an edit
        $form->saving(function (Form $form) {
            $banner = $form->model();
            if (! $banner->exists) {
                return null;
            }
            $request = request();
            $paid = $banner->paidRunningPlacements();
            if ($paid === []) {
                return null;
            }
            $labels = Placements::labels();
            $names = fn (array $types) => implode(', ', array_map(fn ($type) => $labels[$type] ?? $type, $types));

            // the banner carries a placement a country paid for: it stays enabled (the app lists enabled banners only)
            if ($this->switchesOff($request)) {
                $message = __('A country paid for :placements and it is still running: the banner cannot be switched off.', ['placements' => $names($paid)]);
                if (array_keys($request->except(['_method', '_token', '_pjax'])) === ['enable']) {
                    return response()->json(['status' => false, 'message' => $message], 422);
                }

                return $this->refuse($banner, 'enable', $message);
            }

            $chosen = $this->chosenPlacements($request);
            if ($chosen === null) {
                return null;
            }

            $kept = array_values(array_diff($paid, $chosen));
            if ($kept !== []) {
                return $this->refuse($banner, 'display_at', __('A country paid for :placements and it is still running: keep it selected (the time left can be lengthened, never cut).', ['placements' => $names($kept)]));
            }

            // a paid placement is never turned into a lifetime one by an edit: it would have no end left to protect
            $becomesLifetime = Placements::unitOf($request->input('form', $banner->form ?? 1)) === 'lifetime' && Placements::unitOf($banner->form ?? 1) !== 'lifetime';
            if ($becomesLifetime && array_intersect($paid, $chosen) !== []) {
                return $this->refuse($banner, 'form', __('A country paid for :placements and it is still running: it cannot be made a lifetime one (its time can be lengthened to a date).', ['placements' => $names(array_values(array_intersect($paid, $chosen)))]));
            }

            return null;
        });

        $form->saved(function (Form $form) {
            $this->syncDisplays($form->model());
            $this->publish();
            admin_success(__('تمت العملية'), __('تم حفظ البانر بنجاح'));

            return redirect(admin_url('home_carousels'));
        });

        return $form;
    }

    protected function addTimeSettings(Form $form): void
    {
        $form->select('form', trans('time view type'))->options([
            1 => __('hours'),
            2 => __('days'),
            3 => __('months'),
            4 => __('lifetime'),
        ])->when('in', [1, 2, 3], function (Form $form) {
            // ONE field for the three units (#703): a copy per unit was posted and the last one won
            $form->text('input', __('duration'))
                ->rules(['nullable', 'integer', 'min:1', BannerDuration::rule()])
                ->help(__('display duration hours help') . ' / ' . __('display duration days help') . ' / ' . __('display duration months help'));
        });
        $form->switch('enable', trans('Banner enabled'))->states(Common::getSwitchStates())->default(true);
    }

    protected function addContentType(Form $form): void
    {
        // the kinds of event a banner can open are announced by the features that own those pages: none announced, no event choice
        $kinds = array_map(fn (string $label): string => __($label), BannerEventTargets::labelKeys(BannerEventTargets::CAROUSEL));
        $types = ['normal' => __('Normal'), 'link' => __('URL')];
        if ($kinds !== []) {
            $types['event'] = __('Events');
        }

        $type = $form->select('type', trans('type'))->options($types);

        $type->when('in', $kinds !== [] ? ['link', 'event'] : ['link'], function (Form $form) {
            // ONE url field for both types (#703)
            $form->url('url', trans('url'))->rules(['nullable', 'url', 'starts_with:http://,https://']);
        });

        if ($kinds !== []) {
            $type->when('event', function (Form $form) use ($kinds) {
                $form->select('event_type', trans('Banner event kind'))->options($kinds);
            });
        }
    }

    protected function addDisplayLocations(Form $form): void
    {
        $form->multipleSelect('display_at', __('Display At'))
            ->options(Placements::labels())
            ->rules(['array'])
            ->attribute('id', 'display_at_select');

        // the countries are the profile feature's: where it is not installed there is no country placement and no picker
        if (BannerLinks::countriesAvailable()) {
            $form->multipleSelect('country_ids', __('Country'))
                ->options(BannerLinks::countryOptions())
                ->rules(['array']);
        }
    }

    private function refuse(HomeCarousel $banner, string $field, string $message)
    {
        return redirect(admin_url('home_carousels/' . $banner->getKey() . '/edit'))->withInput()->withErrors([$field => $message]);
    }

    /** whether this save sends enable as off (the form posts on/off, the grid switch posts on/off alone) */
    private function switchesOff(Request $request): bool
    {
        return $request->has('enable') && ! in_array(strtolower((string) $request->input('enable')), ['on', '1', 'true', 'yes'], true);
    }

    /** the placements the admin chose, from the form (an array, or a JSON list / comma list as the country screen posts it) */
    private function chosenPlacements(Request $request): ?array
    {
        if (! $request->has('display_at')) {
            return null;
        }

        $raw = $request->input('display_at');
        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            $raw = json_last_error() === JSON_ERROR_NONE && is_array($decoded) ? $decoded : array_map('trim', explode(',', $raw));
        }

        return array_values(array_intersect(array_keys(Placements::labels()), array_filter((array) $raw, fn ($v) => is_string($v) && $v !== '')));
    }

    private function syncDisplays(HomeCarousel $carousel): void
    {
        $request = request();
        $chosen = $this->chosenPlacements($request);
        if ($chosen === null) {
            return;
        }

        $unit = Placements::unitOf($request->input('form', $carousel->form ?? 1));
        $duration = (int) ($request->input('input') ?: ($carousel->input ?? 0));

        $paid = $carousel->paidRunningPlacements();

        $carousel->displays()->whereIn('display_type', array_keys(Placements::labels()))->whereNotIn('display_type', array_merge($chosen, $paid))->delete();
        foreach ($chosen as $type) {
            if (in_array($type, $paid, true)) {
                $this->lengthenPaid($carousel, $type, $unit, $duration);

                continue;
            }
            // the admin's edit of the time makes the row his: no country's booking rewrites it any more
            $carousel->displays()->updateOrCreate(['display_type' => $type], ['duration' => $duration, 'duration_unit' => $unit, 'booked_country_id' => null]);
        }

        if (! BannerLinks::countriesAvailable()) {
            return;
        }

        // a banner kept for countries is shown in the places it shows in, to the users of those countries only; none chosen = every country
        $carousel->setCountries(array_keys(BannerLinks::countryCards((array) $request->input('country_ids', []))));
    }

    /** a placement a country paid for takes the admin's duration only when it ends later than the paid one does (a date, never a lifetime) */
    private function lengthenPaid(HomeCarousel $carousel, string $type, string $unit, int $duration): void
    {
        $display = $carousel->displays()->where('display_type', $type)->first();
        if (! $display) {
            return;
        }

        // a paid placement has the time that was paid for, or a later end: never "no end" (that is the one a later edit could take off unseen)
        if ($unit === 'lifetime' || $display->end_at === null) {
            return;
        }

        $end = Placements::endAt($unit, $duration, $display->created_at ?? Carbon::now());
        if ($end !== null && Placements::ceiling($end)->greaterThan(Carbon::parse($display->end_at))) {
            $display->update(['duration' => $duration, 'duration_unit' => $unit, 'booked_country_id' => null]);
        }
    }

    /** a banner must reach the app the moment it is saved: the version stamp is part of every API cache key */
    private function publish(): void
    {
        Cache::forever('home_carousels_ver', (string) microtime(true));
    }

    public function homeCarouselSettings(Content $content)
    {
        if (! Admin::user()->can('*')) {
            Permission::check('browse-banner-setting');
        }

        return $content->title(trans('Carousel Settings'))->view('banners::homeCarouselSetting', ['countries' => BannerLinks::countriesAvailable()]);
    }
}

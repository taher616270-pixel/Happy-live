<?php

namespace Modules\GamesUtd\Http\Controllers\Web;

use App\Admin\Controllers\MainController;
use Modules\GamesUtd\Entities\AllGame;
use Modules\GamesUtd\Support\PlayTotals;
use App\Support\FailureForLog;
use Encore\Admin\Auth\Permission;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Form;
use Encore\Admin\Grid;
use Encore\Admin\Layout\Content;
use Encore\Admin\Layout\Row;
use Encore\Admin\Show;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class AllGameController extends MainController
{
    protected $title = 'games';
    public $permission_name = 'games';

    public function store()
    {
        Permission::check('create-' . $this->permission_name);

        return parent::store();
    }

    public function show($id, Content $content)
    {
        return parent::show($id, $content
            ->title(trans('Games'))
            ->body($this->detail($id)));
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
        return parent::edit($id, $content
            ->title(trans('Games'))
            ->body($this->form()->edit($id)));
    }

    public function create(Content $content)
    {
        return parent::create($content
            ->title(trans('Games'))
            ->body($this->form()));
    }

    public function index(Content $content)
    {
        $from = PlayTotals::day(request('from_date'));
        $to = PlayTotals::day(request('to_date'));
        if ($from === null || $to === null) {
            [$from, $to] = [now()->startOfMonth(), now()];
        }
        $total = PlayTotals::sum($from, $to);
        $result = number_format($total['lose'] - $total['win']);

        return parent::index($content
            ->title(trans('All Games'))
            ->description('')
            ->row(function (Row $row) use ($result) {
                $row->column(6, $this->grid2());
                $row->column(6, Blade::render('<x-panel.stat-card :label="$label" icon="fa fa-gamepad" :value="$value" />', ['label' => __('Game profits'), 'value' => $result]));
            })

            ->row($this->grid()));
    }

    protected function grid2()
    {
        return view('games::admin.grid.Form.allGameForm')->render();
    }

    protected function grid()
    {
        $grid = new Grid(new AllGame());

        $grid->column('id', __('Id'));
        $grid->column('is_enable', __('Enabled'))->switch();
        $grid->column('custom_id', __('custom_id'));
        $grid->column('name', __('Game name'));
        // The game's provider, by the row's provider_code.
        $grid->column('type', __('Provider'))->display(function () {
            return e(AllGame::providerLabel($this->provider_code));
        });
        $grid->column('url', __('Full Url'));
        $grid->column('mini_url', __('Mini Url'));
        // Encore's ->image() reads the admin upload disk, not the default disk the media urls are built from, so the
        // address is built here.
        $grid->column('image', __('Image'))->display(function ($path) {
            $url = getImagePath($path) ?: asset('images/image.png');
            return \App\Admin\Support\GridImage::product($url, $this->id);
        });

        $importUrl = url(config('admin.route.prefix') . '/all-games/import-json');
        $grid->tools(function ($tools) use ($importUrl) {
            $modalHtml = view('games::admin.grid.Form.importGamesModal', compact('importUrl'))->render();
            $tools->append(
                Blade::render('<div class="pnl-actions"><x-panel.button variant="primary" size="sm" icon="fa fa-cloud-download" data-modal="importJsonModal">{{ $import }}</x-panel.button></div>', ['import' => __('Import JSON')])
                . $modalHtml
            );
        });

        $this->extendGrid($grid);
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
        $show = new Show(AllGame::findOrFail($id));

        $show->field('id', __('Id'));
        $show->field('custom_id', __('custom_id'));
        $show->field('name', __('Game name'));
        $show->field('url', __('Url'));
        // The kit's detail row reads a cell holding only an <img> as empty, so the address is written beside the
        // picture.
        $show->field('image', __('Image'))->unescape()->as(function ($path) {
            $url = getImagePath($path) ?: asset('images/image.png');

            return '<img src="' . e($url) . '" alt="" width="200"><br><span>' . e($url) . '</span>';
        });

        return $show;
    }

    /**
     * Make a form builder.
     *
     * @return Form
     */
    protected function form()
    {
        $form = new Form(new AllGame());
        $this->disableFormTools($form);
        $form->text('custom_id', __('custom_id'));
        // One box in the panel's default language; the other languages come from the translation screen.
        $form->text('name', __('Game name'))->rules(['required', 'string', 'max:191']);
        $form->select('type', __('type'))->options(
            [
                AllGame::TYPE_UTD_GAMES => __('UTD Game'),
            ]
        )->default(AllGame::TYPE_UTD_GAMES);
        $form->image('image', __('Image'));
        $form->switch('is_enable', __('Enabled'));

        // Picks which of the three links below the app gets for this game.
        $form->select('screen_mode', __('screen_mode'))->options(
            [
                0 => __('Half Screen'),
                1 => __('Full Screen'),
                2 => __('HD Half Screen'),
            ]
        )->default(0)
            ->help(__('Display mode of the game. It selects which link below the app loads: Half Screen → Half Screen Link, Full Screen → Full Screen Link, HD Half Screen → HD Half Screen Link.'));

        $form->url('url', __('Full Screen Link'))
            ->help(__('Used when display mode = Full Screen.'));
        $form->url('mini_url', __('Half Screen Link'))
            ->help(__('Used when display mode = Half Screen.'));
        $form->url('hd_url', __('HD Half Screen Link'))
            ->help(__('Used when display mode = HD Half Screen.'));

        // The height of the game's web view, as a percentage of the screen.
        $form->text('height', __('height'))
            ->help(__('Web view height (%) applied when display mode = Full Screen.'));
        $form->text('height_image', __('height_image'))
            ->help(__('Safe-area / image height (%) used by the app layout.'));

        return $form;
    }


    /** Imports games from a JSON url or from pasted JSON. */
    public function importJson(Request $request)
    {
        if (!Admin::user()->can('*')) Permission::check('edit-' . $this->permission_name);

        if ((int) $request->input('game_type', AllGame::TYPE_UTD_GAMES) !== AllGame::TYPE_UTD_GAMES) {
            return $this->importRefused(__('Only UTD Games can be imported'));
        }

        // Pasted JSON wins over the url.
        $pasted = trim((string) $request->input('json_data'));
        $url = trim((string) $request->input('json_url'));
        if ($pasted !== '') {
            $games = json_decode($pasted, true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                return $this->importRefused(__('Invalid JSON format: :error', ['error' => json_last_error_msg()]));
            }
        } elseif ($url !== '') {
            try {
                $response = Http::timeout(15)->get($url);
            } catch (\Throwable $e) {
                Log::error('[AllGameController] importJson fetch failed', FailureForLog::of($e));

                return $this->importRefused(__('The link could not be opened. Check the address and its security certificate, then try again.'));
            }
            if (!$response->successful()) {
                return $this->importRefused(__('Failed to fetch JSON from URL. HTTP Status: :status', ['status' => $response->status()]));
            }
            $games = $response->json();
        } else {
            return $this->importRefused(__('Please provide a JSON URL or paste JSON data'));
        }

        if (!is_array($games) || empty($games)) {
            return $this->importRefused(__('JSON must be a non-empty array of game objects'));
        }

        foreach (array_values($games) as $index => $game) {
            if (!is_array($game) || !isset($game['gameId'], $game['name'], $game['full_url'])) {
                return $this->importRefused(__('Game number :number has no gameId, name or full_url.', ['number' => $index + 1]));
            }
        }

        [$added, $updated] = DB::transaction(fn (): array => $this->saveImported($games));

        admin_toastr(__('Import finished. New games: :added. Updated games: :updated.', ['added' => $added, 'updated' => $updated]), 'success');

        return redirect(url(config('admin.route.prefix') . '/all-games'));
    }

    /**
     * A game already in the catalogue gets its new links only: its name is the admin's to write. A new game starts
     * enabled, with the English name in both columns, because the provider's 'title' is Chinese; the admin translates
     * it from the panel.
     *
     * @return array{0: int, 1: int} the games added and the games updated
     */
    private function saveImported(array $games): array
    {
        $known = AllGame::whereIn('custom_id', array_column($games, 'gameId'))->get()->keyBy('custom_id');
        $added = $updated = 0;

        foreach ($games as $game) {
            $links = [
                'url' => $game['full_url'],
                'hd_url' => $game['hd_url'] ?? null,
                'mini_url' => $game['half_url'] ?? null,
                'type' => AllGame::TYPE_UTD_GAMES,
            ];
            $existing = $known->get($game['gameId']);
            if ($existing !== null) {
                $existing->update($links);
                $updated++;
                continue;
            }
            $known->put($game['gameId'], AllGame::create($links + [
                'custom_id' => $game['gameId'],
                'name' => $game['name'],
                'name_en' => $game['name'],
                'is_enable' => 1,
            ]));
            $added++;
        }

        return [$added, $updated];
    }

    private function importRefused(string $why)
    {
        admin_toastr($why, 'error');

        return back();
    }
}

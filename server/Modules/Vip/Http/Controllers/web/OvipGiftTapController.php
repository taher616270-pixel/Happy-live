<?php

namespace Modules\Vip\Http\Controllers\web;

use App\Admin\Controllers\MainController;
use App\Admin\Support\MediaTypeForm;
use Modules\Vip\Entities\OVip;
use Encore\Admin\Form;
use Encore\Admin\Grid;
use Modules\Vip\Entities\VipPrivilege;
use Encore\Admin\Layout\Row;
use Encore\Admin\Widgets\Box;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Layout\Content;
use Encore\Admin\Controllers\HasResourceActions;
use Illuminate\Http\Request;
use App\Services\UserCounterServices;


class OvipGiftTapController extends MainController
{

    use HasResourceActions;
    public $permission_name = 'vip-gift';

    public function index(Content $content)
    {
        $url = url('/admin/ovip');
        $back = __('back');

        $buttonHTML = \App\Admin\Grid\KitCell::link($url, $back, 'fa fa-arrow-left');

        $ovip = null;
        $ovipId = request('ovip_id');
        if (is_string($ovipId) && ctype_digit($ovipId) && $ovipId !== '') {
            $ovip = OVip::find((int) $ovipId);
        } elseif (request('level')) {
            $ovip = OVip::where('level', request('level'))->first();
        }

        return parent::index($content
            ->title(trans('Privileges'))
            ->row($buttonHTML)
            ->row(function (Row $row) use ($ovip) {
                $row->column(12, $this->tabsComponent($ovip?->privilegs, $ovip?->id, $ovip?->privilegs->first()?->type));
            })
            ->row(function (Row $row) use ($ovip) {
                $type = request('type');

                // the text of a privilege's page comes with its registration (description); a kind without one opens the products grid
                $kind = is_numeric($type) ? \Modules\Vip\Support\Privileges\PrivilegeKinds::get((int) $type) : null;
                $privilegeText = isset($kind['description']) ? \Modules\Vip\Support\Privileges\PrivilegeKinds::describe((int) $type) : null;

                if ($privilegeText !== null) {
                    $vipPrivilege = \Modules\Vip\Support\Privileges\PrivilegeKinds::query()->where('type', $type)->first();
                    $image = getImagePath($vipPrivilege->img1 ?? '');

                    $row->column(12, view('vip::admin.partials.privilege_description', [
                        'image' => \App\Admin\Support\GridImage::product($image, 'privilege'),
                        'text' => $privilegeText,
                    ])->render());
                } else {
                    $row->column(12, $this->gridDynamic($ovip?->level, $ovip?->privilegs->first()?->type));
                }
            }));
    }
    public function create(Content $content)
    {
        return parent::create($content
            ->header(trans('admin.create'))
            ->description(trans('admin.description'))
            ->body($this->form()));
    }

    public function show($id, Content $content)
    {
        return parent::show($id, $content
            ->title(trans('gift')));
    }

    public function edit($id, Content $content)
    {

        return parent::edit($id, $content
            ->title(trans('gift'))
            ->body($this->form()->edit($id)));
    }

    protected function gridDynamic($level, $firstType)
    {

        $type = request()->get('type', $firstType);
        $grid = new Grid(new (app(\Modules\Vip\Contracts\VipWares::class)->modelClass()));

        // get_type 1 = an exclusive VIP-only ware created here; 4/6 = an
        // existing store item this level points to instead of a duplicate
        // copy (owner decision, voice-room/meow-live-backend#329) via the
        // "link an existing item" tool below.
        $baseQuery = app(\Modules\Vip\Contracts\VipWares::class)->levelItems((int) $level, $type);

        $grid->model()->setModel($baseQuery->getModel());
        $grid->model()->setQuery($baseQuery->toBase());

        $count = (clone $baseQuery)->count();

        $grid->id(__('ID'));
        if ($type == 18 ||  $type == 21) {
            $grid->column('color', __('Color'))->display(function ($color) {
                $color = e($color);
                return "<div style='width: 30px; height: 30px; background-color: {$color}; border: 1px solid var(--border); border-radius: 4px;'></div>";
            });
        } else {
            $grid->column('name', __('name'))->display(function ($name) {

                return \App\Support\I18n\Translated::of($this, 'name');
            });

            $grid->column('show_img', __('show_img'))->display(function ($path) {
                /** @var Ware $this */
                $defaultImage = asset("images/image.png");
                $url = getImagePath($path) ?? $defaultImage;
                if (!isImageExists($url)) {
                    $url = $defaultImage;
                }
                return \App\Admin\Support\GridImage::product($url, $this->id);
            });
            $grid->column('img2', __('show_img'))->display(function ($path) {
                /** @var Ware $this */
                $defaultImage = asset("images/image.png");
                $url = getImagePath($path) ?? $defaultImage;
                if (!isImageExists($url)) {
                    $url = $defaultImage;
                }
                return \App\Admin\Support\GridImage::product($url, $this->id);
            });


            $grid->title(__('title'))->display(function ($name) {

                return \App\Support\I18n\Translated::of($this, 'title');
            });;
        }

        if (Admin::user()->can('delete-' . $this->permission_name) || Admin::user()->can('*') || Admin::user()->can('edit-' . $this->permission_name)) {
            $permission = $this->permission_name;
            $grid->column('actions', __('Actions'))->display(function () use ($type, $permission) {

                $id = $this->id;

                $canEdit = \Admin::user()->can('edit-' . $permission) || \Admin::user()->can('*');
                $canDelete = \Admin::user()->can('delete-' . $permission) || \Admin::user()->can('*');

                return view('vip::admin.partials.gift_row_actions', [
                    'editUrl' => $canEdit ? admin_url("ware-gifts/{$id}/edit") : null,
                    'deleteUrl' => $canDelete ? admin_url("ware-gifts/{$id}") : null,
                ])->render();
            })->style('min-width:120px')->setAttributes(['style' => 'text-align:center']);
        }

        $grid->disableActions();
        $grid->actions(function ($actions) {
            $actions->disableView();
            $actions->disableEdit();
            $actions->disableDelete();
        });
        $grid->disableCreateButton();
        $this->extendGrid($grid);
        $grid->disableExport();
        if ($firstType && (Admin::user()->can('create-' . $this->permission_name) || Admin::user()->can('*'))) {

            if ($count < 1) {
                $grid->tools(function (Grid\Tools $tools) use ($level, $type,) {
                    $level = $level ?? request('level');
                    $url =    url('admin/ware-gift/' . $level . '/' . $type);
                    $customButtonHTML = \App\Admin\Grid\KitCell::link($url, __('add'), 'fa fa-plus');
                    $tools->append($customButtonHTML);
                    $tools->append($this->linkExistingWareFormHTML($level, $type));
                });
            }
        }

        return $grid;
    }
    public function destroy($id)
    {
        $ware = app(\Modules\Vip\Contracts\VipWares::class)->find($id);
        $ovip = Ovip::where('level', $ware->level)->first();
        $type = $ware->type;

        // get_type 1 is an exclusive row this screen created for this level
        // alone - safe to delete outright. get_type 4/6 is a REAL store item
        // this level only points to (#329, "link an existing item" below);
        // deleting it here would delete it from the store too. Unlink
        // instead: clear level/is_active_for_vip so the store item survives
        // and simply stops being this level's privilege.
        if ((int) $ware->get_type !== 1) {
            $ware->update(['level' => null, 'is_active_for_vip' => 0]);

            return redirect()->to(url('admin/ovip-gift/' . $ovip->id) . '?type=' . $type);
        }

        try {
            $ware->delete();
        } catch (\Exception $e) {
            // WareObserver::deleting() blocks this (still given as a prize)
            // by throwing - this route bypasses Form::destroy(),
            // which is what normally turns that into a status:false JSON
            // response, so it is caught here instead of crashing to a raw 500
            // after nothing was actually deleted.
            admin_error($e->getMessage());
            return back();
        }

        $url = url('admin/ovip-gift/' . $ovip->id) . '?type=' . $type;
        return redirect()->to($url);
    }

    /**
     * Owner decision, voice-room/meow-live-backend#329: a VIP level can point
     * to an item that already exists in the store instead of forcing a
     * duplicate copy. This links an EXISTING, still-unlinked store ware
     * (get_type 4/6) to this level+type by setting level/is_active_for_vip -
     * the row itself is untouched otherwise, so it stays exactly as
     * purchasable in the store as it was before.
     */
    public function linkExistingWare(Request $request, $level, $type)
    {
        if (!Admin::user()->can('create-' . $this->permission_name) && !Admin::user()->can('*')) {
            admin_error(__('admin.deny'));
            return back();
        }

        $ware = app(\Modules\Vip\Contracts\VipWares::class)->unlinkedStoreItem($request->input('ware_id'), $type);

        if (!$ware) {
            admin_error(__('Item not found or already linked to a VIP level'));
            return back();
        }

        $ware->update(['level' => $level, 'is_active_for_vip' => 1]);

        $ovip = Ovip::where('level', $level)->first();
        return redirect()->to(url('admin/ovip-gift/' . $ovip->id) . '?type=' . $type);
    }

    /**
     * The select lists store wares of this same type not linked to ANY VIP
     * level yet (level IS NULL) - the same set linkExistingWare() itself
     * re-validates server-side, so a stale page cannot link an item twice.
     * Renders nothing when there is nothing eligible, same as the grid
     * hiding empty columns rather than showing a dead control.
     */
    private function linkExistingWareFormHTML($level, $type): string
    {
        $eligible = app(\Modules\Vip\Contracts\VipWares::class)->unlinkedStoreItems($type);

        if ($eligible->isEmpty()) {
            return '';
        }

        return view('vip::admin.partials.link_existing_ware', [
            'action' => url('admin/ware-gift/' . $level . '/' . $type . '/link'),
            'wares' => $eligible,
        ])->render();
    }

    protected function form()
    {
        $form = new Form(new (app(\Modules\Vip\Contracts\VipWares::class)->modelClass()));
        $this->disableFormTools($form);
        $isEditing = $form->isEditing();
        if (!$isEditing) {
            $form->hidden('level')->value(request('level'));
            $form->hidden('type')->value(request('type'));
            $form->hidden('is_active_for_vip')->value(1);
            $form->hidden('get_type')->value(1);
            $form->hidden('enable')->value(1);
        }


        $id = request()->route('ware_gift');
        $ware = app(\Modules\Vip\Contracts\VipWares::class)->find($id);

        $isType18or21 = in_array(request('type'), [18, 21]);


        if (!$isType18or21 && ($isEditing && $ware && !in_array($ware->type, [18, 21]))) {

            // dd($isType18or21, $isEditing, $ware?->type);
            $form->display('ID');
            $form->text('name', trans('name'));
            $form->text('title', trans('title'));

            $form->image('show_img', trans('img'))
                ->default('1.png');

            $form->file('img2', trans('show'));

            $form->keyValue('key_json', 'key_json');
            $form->text('key', trans('key'));

            if ($isEditing) {
                $form->select('image_type1', __('image_type'))->options([
                    'svga' => __('svga'),
                    'alpha' => __('alpha'),
                    'mp4' => __('mp4'),
                    'vap' => __('vap'),
                    'png' => __('image:(jpg, jpeg, png,gif, bmp, tiff, svg, webp, mov, avi, wmv, flv, mkv, webm)'),
                ])->attribute(['id' => 'image_type1']);
                MediaTypeForm::autoDetect(['img2' => 'image_type1']);
            }

            if (request('type') == 5 || ($isEditing && $ware && $ware->type == 5)) {
                $form->html('<h1>' . __('padding') . '</h1>');
                $form->decimal('top', __('top'))->default(20);
                $form->decimal('left', __('left'))->default(15);
                $form->decimal('right', __('right'))->default(15);
                $form->decimal('bottom', __('bottom'))->default(15);
            }
        }



        if ($isType18or21 || ($isEditing && $ware && in_array($ware->type, [18, 21]))) {

            // a product with no colour yet opens the picker on the panel's own strong-border grey, not on a colour written here
            $pickedColour = ($ware->color ?? \App\Support\PanelColors::resolved()['light']['border_strong']);

            $form->html(
                '<div class="form-group"><label for="color">' . e(__('vip product color')) . '</label>'
                . '<div class="form-text text-muted">' . e(__('vip product color hint')) . '</div>'
                . \Illuminate\Support\Facades\Blade::render('<x-panel.color-input name="color" :value="$value" />', ['value' => $pickedColour])
                . '</div>'
            );
        }


        $form->saving(function (Form $form) use ($isEditing, $isType18or21) {
            if (request('color')) {
                \Illuminate\Support\Facades\Validator::make(['color' => request('color')], ['color' => [new \App\Admin\Rules\PanelHexColor()]])->validate();
                $form->model()->color = \App\Admin\Rules\PanelHexColor::normalize((string) request('color'));
            }
            if (isset($form->key_json) && is_array($form->key_json)) {
                // Normalize posted structure to ['keys' => [...], 'values' => [...]]
                // Handle both formats: the KeyValue widget posts ['keys'=>[], 'values'=>[]]
                // but $form->key_json may also be an associative map like ['k'=>'v'] when coming from model.
                if (array_key_exists('keys', $form->key_json) && array_key_exists('values', $form->key_json)) {
                    $keys = $form->key_json['keys'] ?? [];
                    $values = $form->key_json['values'] ?? [];

                    $newKeys = [];
                    $newValues = [];
                    foreach ($keys as $i => $k) {
                        $v = $values[$i] ?? null;
                        if ($k !== null && $k !== '' || $v !== null && $v !== '') {
                            $newKeys[] = $k;
                            $newValues[] = $v;
                        }
                    }

                    if (empty($newKeys)) {
                        $form->key_json = ['keys' => [], 'values' => []];
                    } else {
                        $form->key_json = ['keys' => $newKeys, 'values' => $newValues];
                    }
                } else {
                    // Convert associative map to keys/values arrays
                    $newKeys = [];
                    $newValues = [];
                    foreach ($form->key_json as $k => $v) {
                        if ($k !== null && $k !== '' || $v !== null && $v !== '') {
                            $newKeys[] = $k;
                            $newValues[] = $v;
                        }
                    }

                    if (empty($newKeys)) {
                        $form->key_json = ['keys' => [], 'values' => []];
                    } else {
                        $form->key_json = ['keys' => $newKeys, 'values' => $newValues];
                    }
                }
            } else {
                // Ensure the field has the expected structure for KeyValue
                $form->key_json = ['keys' => [], 'values' => []];
            }


            $id = $form->model()->id;
            $level = $form->model()->level ?? request('level');
            $type = $form->model()->type ?? request('type');
            $exists = app(\Modules\Vip\Contracts\VipWares::class)->ownItemExists($level, $type, $id ?: null);

            if (!in_array($type, [18, 21])) {
                $final = MediaTypeForm::resolveOnSaving($form, 'img2', 'image_type1', assignTo: 'image_type');

                if ($isEditing && is_null($final)) {
                    // Visible refusal: the old flash+redirect was swallowed by
                    // the pjax submit, so the save looked like a no-op.
                    return MediaTypeForm::typeRequiredResponse();
                }
            }

            (new UserCounterServices())->eventUsers('ware');
        });

        $form->saved(function (Form $form) {
            $ovip = Ovip::where('level', $form->model()->level)->first();
            $url = url('admin/ovip-gift/' . $ovip->id) . '?type=' . $form->model()->type;
            return redirect()->to($url);
        });

        return $form;
    }




    private function tabsComponent($privileges, $level, $type)
    {
        $content = new Row();

        // #710: the tab names come from WareType (one vocabulary, 20 languages); the stored name is only the fallback for a type
        // the enum does not know.
        $privilegeTypes = $privileges?->mapWithKeys(fn ($p) => [
            $p->type => app(\Modules\Vip\Contracts\VipWares::class)->typeLabel($p->type, \App\Support\I18n\Translated::of($p, 'name')),
        ])->sortKeys();

        $currentType = request()->get('type', $privilegeTypes?->keys()->first());

        // The alert says "this VIP level has no privilege types yet" and links to
        // admin/ovip/{level}/edit, so it needs a level. On the bare index URL there
        // is none and the link rendered as admin/ovip//edit.
        $alert = !$type && $level !== null;

        $box = new Box(
            content: view('vip::admin.grid.Form.privilegeTabs', [
                'types' => $privilegeTypes,
                'currentType' => $currentType,
                'alert' => $alert,
                'level' => $level,
            ])
        );

        $content->column(12, $box);

        return $content;
    }
}

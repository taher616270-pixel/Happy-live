<?php

namespace App\Admin\Controllers;

use App\Admin\Support\AdminAccountParts;
use App\Models\Admin;
use App\Models\User;
use Encore\Admin\Auth\Permission;
use Encore\Admin\Form;
use Encore\Admin\Layout\Content;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\MessageBag;
use App\Admin\Actions\DeleteUser;

class AdminUserController extends EncorUsersController
{
// \Encore\Admin\Controllers\UserController

    protected $model;

    public $permission_name = 'auth-users';

    public function __construct ()
    {
        $userModel = Admin::class;
        $this->model = new $userModel;
    }

    public function grid ()
    {

        $grid =  parent::grid();

        // the columns the features add (their parts)
        foreach (AdminAccountParts::all() as $part) {
            $part->gridColumn($grid);
        }

        $grid->actions(function ( $actions) {
                $actions->disableDelete();
                $actions->add(new DeleteUser());
        });

        return $grid;

    }

    public function update ( $id )
    {
        $user = Admin::query ()->findOrFail ($id);
        if (\App\Admin\Fields\Password::changes(\request('password'), $user->password) || mb_strtolower(trim((string) \request('email'))) !== (string) $user->email){
            DB::table ('admin_users')->where ('id', $user->id)->update (['remember_token' => null]);
            DB::table ('sessions')->where ('user_id',$user->id)->delete ();
        }
        return parent ::update ($id);
    }

    public function destroy ( $id )
    {
        // Form::destroy() deletes every id of a "5,1" batch; the protected-account
        // check runs on each one (id 1 and every platform-admin role), before any write.
        $id = \App\Support\BatchIds::normalize($id);
        $batch = explode(',', $id);

        foreach ($batch as $one) {
            $user = $this->model->find($one);
            if ($user && $user->isPlatformAdmin()) {
                return response ()->json (['error'=>'','message'=>__('admin cant be deleted')]);
            }
            // This page is the platform panel's. An account a feature owns (a BD, a country or region manager and their sub-accounts, whatever a
            // feature adds tomorrow) is deleted from that feature's own page, where its balances, agencies and app user are settled; deleting it
            // here would only run the generic observer and leave the rest behind. Refused for the whole batch, before any write.
            if ($user && \App\Http\Middleware\AuthenticateWeb::ownedByAFeature($user->type)) {
                return response ()->json (['error'=>'','message'=>__('This account belongs to a feature page. Delete it from there.')]);
            }
        }

        // What a feature owns is never deleted with its owner's account here: the permission check lives in
        // parent::destroy, so nothing is touched before it has run.
        // The form deletes through Encore's model and swallows a failure into {status:false, message}: the batch is one transaction that this
        // answer decides (the BD's balances recorded by PanelAccountObserver stand with the delete, or none of it does).
        DB::beginTransaction();
        try {
            $response = parent ::destroy ($id);
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }
        $failed = $response instanceof \Illuminate\Http\JsonResponse && ($response->getData(true)['status'] ?? true) === false;
        $failed ? DB::rollBack() : DB::commit();

        return $response;

    }

    public function form ()
    {

        $form =  parent ::form ();
        $form->saving(function (Form $form) {
            // A panel account made here is an employee: the sign-in gate looks accounts up by type, and a NULL type reads as "account not found"
            if (! $form->model()->exists && blank($form->model()->type)) {
                $form->model()->type = 'employee';
            }

            // what the features' parts refuse (run BEFORE any write; a failure aborts the save)
            $errors = [];
            foreach (AdminAccountParts::all() as $part) {
                $errors = array_merge($errors, $part->validate($form->model()->id, (array) request('roles', [])));
            }

            if ($errors) {
                $error = new MessageBag([
                    'title'   => __('Portal binding error'),
                    'message' => implode("\n", $errors),
                ]);
                return back()->with(compact('error'))->withInput();
            }
        });

        $form->saved(function (Form $form) {
            $admin = $form->model()->fresh('roles');
            foreach (AdminAccountParts::all() as $part) {
                $part->saved($admin, (array) request('roles', []));
            }
        });

        $form->deleted(function (Form $form) {
            foreach (AdminAccountParts::all() as $part) {
                $part->deleted((int) $form->model()->id);
            }
        });
        return $form;
    }

    /** the fields the features' parts add, directly after the roles select (parent form hook) */
    protected function afterRolesFields(Form $form): void
    {
        foreach (AdminAccountParts::all() as $part) {
            $part->fields($form);
        }
    }

}

<?php

namespace Modules\AgencyApp\Http\Controllers\web\Concerns;

use Encore\Admin\Form;
use Encore\Admin\Show;
use Modules\AgencyApp\Entities\Agency;

/** The show page and the edit form of an agency application: the same on the pending list and on its history. */
trait AgencyRequestScreen
{
    /**
     * Make a show builder.
     *
     * @param mixed $id
     * @return Show
     */
    protected function detail($id)
    {
        $show = new Show(Agency::findOrFail($id));

        $show->field('id', __('Id'));
        $show->field('owner_id', __('Owner id'));
        $show->field('name', __('Name'));
        $show->field('notice', __('Notice'));
        $show->field('status', __('Status'));
        $show->field('phone', __('Phone'));
        $show->field('url', __('Url'));
        $show->field('img', __('Img'));
        $show->field('contents', __('Contents'));
        $show->field('created_at', __('Created at'));
        $show->field('updated_at', __('Updated at'));
        $show->field('old_usd', __('Old usd'));
        $show->field('target_usd', __('Target usd'));
        $show->field('target_token_usd', __('Target token usd'));
        $show->field('app_owner_id', __('App owner id'));
        $show->field('salary', __('Earnings'));
        $show->field('agency_manger_id', __('Agency manager id'));
        $show->field('agency_dash_manger_id', __('Agency dash manager id'));
        $show->field('deleted_at', __('Deleted at'));

        return $show;
    }

    /**
     * Make a form builder.
     *
     * @return Form
     */
    protected function form()
    {
        $form = new Form(new Agency());

        // Descriptive fields only. status, owner, money and password are never
        // taken from this form: a request is accepted, and its owner and
        // targets set, only through AcceptAgencyAction (#139 - one PUT used to
        // accept a pending request for another owner at target_usd 99999).
        $form->text('name', __('Name'));
        $form->text('notice', __('Notice'))->default('notice');
        $form->mobile('phone', __('Phone'));
        $form->url('url', __('Url'));
        $form->image('img', __('Img'));
        $form->textarea('contents', __('Contents'));

        return $form;
    }
}

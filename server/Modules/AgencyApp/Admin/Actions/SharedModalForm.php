<?php

namespace Modules\AgencyApp\Admin\Actions;

use Encore\Admin\Actions\Interactor\Form;
use Encore\Admin\Admin;

/**
 * #463: a RowAction with a form() prints its own copy of the form's modal for EVERY row
 * (laravel-admin gives each row action instance a fresh modal id): 16 identical ~1 KB
 * modals on a page of 20 users, and again in every pjax fragment.
 *
 * The modal's content does not depend on the row - the row is identified by the link's
 * own data-_key, which the handler posts - so one modal with a fixed id serves them all.
 * The handler script already reads the modal id from the clicked link's `modal`
 * attribute, so every row link simply points at the same id, and the HTML is added to the
 * page once per request.
 */
class SharedModalForm extends Form
{
    public function getModalId()
    {
        return strtolower(str_replace(chr(92), '-', get_class($this->action))) . '-modal';
    }

    public function addModalHtml()
    {
        $attributes = request()->attributes;
        $key = 'shared_modal_form.' . $this->getModalId();

        if ($attributes->get($key)) {
            return;
        }

        $attributes->set($key, true);

        parent::addModalHtml();
    }
}

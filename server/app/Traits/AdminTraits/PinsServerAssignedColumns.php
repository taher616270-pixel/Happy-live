<?php

namespace App\Traits\AdminTraits;

use Encore\Admin\Form;

/**
 * Server-assigned columns: tenancy, ownership and screen identity that the
 * request is never allowed to choose.
 *
 * Lifted verbatim out of ManagesEncorUserResource (which still uses it, so the
 * two sub-account screens keep the exact behaviour they had) because the root
 * cause it addresses is not specific to that screen. It was measured at 20+
 * form sites: a column pinned with
 * `$form->hidden('col')->default($serverValue)` and nothing else.
 *
 * A hidden field is not a guard. Encore\Admin\Form\Field\Hidden is an empty
 * Field subclass with no server-side pinning; default() only seeds the value
 * attribute of the rendered HTML. Form::prepare() then does
 *
 *     $this->inputs = array_merge($this->removeIgnoredFields($data), $this->inputs);
 *
 * i.e. the RAW REQUEST is merged over whatever the fields carry, so the
 * browser's value is the one that reaches the write.
 *
 * saving() is the enforcement point, and it is the only one available here,
 * because prepare() calls callSaving() BEFORE it derives $this->updates from
 * $this->inputs. A value written here is the value persisted, and it is
 * written whether or not the request carried the column at all.
 *
 * The hidden field still has to stay. prepareInsert()/prepareUpdate() drop any
 * column with no field behind it, so a column set only in saving() would be
 * stripped before the insert. Two layers, each doing what the other cannot:
 * the field makes the column exist, saving() decides its value.
 *
 * On edit the columns are pinned back to their STORED value, not to the
 * current actor's. That is the half that blocks re-parenting: without it an
 * actor from another tenant who can reach the update route at all would rewrite
 * the owning column to themselves, and an actor inside the tenant would move a
 * record out of it. It also leaves rows this screen did not create exactly as
 * they were.
 */
trait PinsServerAssignedColumns
{
    /**
     * @param array<string, mixed> $serverAssigned column => value to use on create
     */
    protected function pinTenancyOnSave(Form $form, array $serverAssigned): void
    {
        $form->saving(function (Form $form) use ($serverAssigned) {
            $creating = $form->isCreating();

            foreach ($serverAssigned as $column => $value) {
                $form->$column = $creating ? $value : $form->model()->getOriginal($column);
            }
        });
    }
}

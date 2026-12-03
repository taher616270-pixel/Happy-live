<?php

namespace App\Admin\Fields;

use Encore\Admin\Form;
use Encore\Admin\Form\Field\Password as BasePassword;

/**
 * The one password input the form builder renders on the panel (create/edit of
 * tenant, feature-portal and entity accounts, staff, profile).
 * Registered over the stock `password` field in AppServiceProvider; login
 * screens are hand-written Blade, not this field.
 *
 * Opts out of the browser's saved-credentials autofill, so a new
 * account's form never opens pre-filled with the logged-in operator's login.
 *
 * On an EDIT form the box shows a fixed
 * dummy value - dots, so it looks "filled" and nobody is asked to retype the
 * password - and NEVER the stored bcrypt hash (which used to be written into the
 * page source; Encore prefills the field from the model, and the confirmation
 * field's default() returned the hash too). On save, an empty box or the dummy
 * value means "unchanged": the stored hash is put back before any controller's
 * own saving() hook runs, so none of them rehashes it. Anything else is a new
 * password and goes through the controller's own hashing, as before. On create
 * the box stays empty and required.
 *
 * "Required" is a create-time rule: it is dropped from the PUT rules, otherwise
 * an empty box (= unchanged) would fail validation. A partial PUT (the grid's
 * inline switches post one field and nothing else) never carries `password`, and
 * Encore skips fields that are not in the request, so it never touches it.
 */
class Password extends BasePassword
{
    /** Shown instead of the stored hash. Never a real password: posted back, it means "unchanged". */
    public const PLACEHOLDER = '••••••••••••';

    /**
     * A NEW panel password is at least 8 characters. nullable: an empty box means "unchanged" on an edit (and an untouched box posts
     * the 12-character placeholder), so only a password that is being SET is measured; an existing shorter one keeps working.
     */
    public const SETTINGS_RULES = 'confirmed|required|nullable|min:8';

    /** A panel account's own settings form: who it is (name, avatar) and the password boxes. */
    public static function settingsForm(): Form
    {
        $class = config('admin.database.users_model');

        $form = new Form(new $class());

        // the e-mail the account signs in with (lower case, unique) is the account's own to change
        AccountEmail::add($form);
        $form->text('name', trans('admin.name'))->rules('required|string|max:255');
        $form->image('avatar', trans('admin.avatar'));
        self::addSettingsFields($form);

        return $form;
    }

    /** The password and confirmation boxes of a panel settings form (both boxes always open empty). */
    public static function addSettingsFields(Form $form): void
    {
        $form->password('password', trans('admin.password'))->rules(self::SETTINGS_RULES);
        $form->password('password_confirmation', trans('admin.password_confirmation'))->rules('required');
    }

    /**
     * Did a posted value ask for a different password than the stored hash?
     * Empty, the dummy value and (legacy forms, old pages still open in a tab)
     * the hash itself all mean no.
     */
    public static function changes(mixed $posted, ?string $storedHash): bool
    {
        if ($posted === null || $posted === '' || $posted === self::PLACEHOLDER) {
            return false;
        }

        return $posted !== $storedHash;
    }

    /**
     * Encore's isEditing() is true only on routes NAMED *.edit / *.update; the
     * portals' settings page and its update-setting route have no such name. A
     * form whose model already has a key is an edit whatever the route is called.
     */
    private static function isEdit(Form $form): bool
    {
        if ($form->model()->getKey() !== null) {
            return true;
        }

        // isEditing() reads the route's name: a field rendered outside a routed request
        // (a unit test, a console render) has no route and must not blow up.
        return request()->route() !== null && $form->isEditing();
    }

    /** a form that asks for the box to be EMPTY on an edit (no dots): an empty box already means "unchanged" on save (changes()) */
    private bool $blankOnEdit = false;

    public function blankOnEdit(): static
    {
        $this->blankOnEdit = true;

        return $this;
    }

    public function setForm(Form $form = null)
    {
        parent::setForm($form);

        if ($form && $this->column === 'password') {
            // submitted() runs BEFORE Encore merges the request into the inputs and drops the
            // ignored columns, so an untouched box is removed from the save altogether: the
            // stored hash is never written back. Writing it back would run it through the
            // model's own setPasswordAttribute() (each such model bcrypt() it),
            // hashing the hash and locking the account.
            $form->submitted(function (Form $form) {
                if (! self::isEdit($form) || ! request()->has('password')) {
                    return;
                }

                if (! self::changes(request('password'), $form->model()->password)) {
                    $form->ignore('password');
                }
            });
        }

        return $this;
    }

    public function getRules()
    {
        $rules = parent::getRules();

        // Only the account password: current_password (the settings page's proof of
        // identity) stays required on every save.
        if (request()->isMethod('PUT') && in_array($this->column, ['password', 'password_confirmation'], true) && is_array($rules)) {
            $rules = array_values(array_filter($rules, fn ($rule) => $rule !== 'required'));
        }

        // The dummy value means "unchanged" on an edit, so it cannot be a new password
        // there; on create it would simply be stored as one - refused.
        if (request()->isMethod('POST') && $this->column === 'password' && is_array($rules)) {
            $rules[] = 'not_in:' . self::PLACEHOLDER;
        }

        return $rules;
    }

    public function render()
    {
        $this->defaultAttribute('autocomplete', 'new-password');

        if (in_array($this->column, ['password', 'password_confirmation'], true)) {
            // the stored hash is never printed: not as the value, and not through the confirmation box's default() either.
            // On an edit the box shows the dummy dots, or nothing when the form asked for an empty box (blankOnEdit).
            $this->value = $this->form instanceof Form && self::isEdit($this->form) && ! empty($this->form->model()->password)
                ? ($this->blankOnEdit ? '' : self::PLACEHOLDER)
                : null;
            $this->default = null;
        }

        return parent::render();
    }
}

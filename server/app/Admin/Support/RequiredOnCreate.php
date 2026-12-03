<?php

namespace App\Admin\Support;

use Encore\Admin\Form;
use Encore\Admin\Form\Field;
use Illuminate\Support\Arr;

/**
 * Mandatory fields are mandatory on create even when the request leaves them out.
 *
 * laravel-admin's Field::getValidator() returns early when a field's key is not
 * in the input, so `required` only ever checks fields that were sent. On an
 * update that is load-bearing - an inline switch posts one column and must not
 * be held to the rest of the form. On a CREATE it meant a POST with no fields
 * inserted a row with every mandatory column NULL. A field declared
 * ->required() is worse: that sets only the HTML attribute, with no server rule
 * behind it at all.
 *
 * attach() adds one invisible field to every Form. It has no column of its own
 * that is ever written (ignored, never rendered), and a validator closure,
 * which laravel-admin calls unconditionally. On a create it runs Laravel's
 * `required` over every mandatory field, so an absent key and a blank value
 * fail alike: ConvertEmptyStringsToNull turns `question=` into null with the key
 * still present, which a key check alone let through. The input is
 * request()->all(), which carries uploaded files, so a chosen file passes and
 * an empty file input fails. Updates are left exactly as they were.
 *
 * A field inside a when() branch is mandatory only while its branch is shown.
 * On submit laravel-admin disables every input of a hidden branch
 * (Form\Builder::addCascadeScript), so the browser never sends them; requiring
 * them refused every valid create that picked another branch. The branch is
 * judged against the submitted value of its parent field with the operators of
 * CanCascadeFields::hitsCondition, and a branch that cannot be judged (parent
 * absent or blank, operator unknown) is treated as hidden.
 */
final class RequiredOnCreate
{
    public const COLUMN = '__required_on_create';

    public static function attach(Form $form): void
    {
        $guard = new Field\Hidden(self::COLUMN);
        $guard->setDisplay(false);
        // laravel-admin runs this with Closure::call($field), which rebinds
        // self:: to the field class - hence the class name spelled out.
        $guard->validator(function (array $input) use ($form) {
            if (!RequiredOnCreate::isCreate($form)) {
                return false;
            }

            $rules = [];
            $messages = [];
            $labels = [];

            foreach (RequiredOnCreate::mandatoryFields($form, $input) as $field) {
                $rules[$field->column()] = 'required';
                $labels[$field->column()] = $field->label();

                // A field's messages are keyed by rule for its own validator;
                // scoped to its column so one field's text never reaches another.
                foreach ($field->getValidationMessages() as $rule => $message) {
                    $messages[str_starts_with($rule, $field->column() . '.') ? $rule : $field->column() . '.' . $rule] = $message;
                }

                // A multiple select / checkbox posts a hidden `col[]=` so an
                // untouched one arrives as [null], which `required` counts.
                $value = Arr::get($input, $field->column());
                if (is_array($value)) {
                    Arr::set($input, $field->column(), array_filter($value, fn ($v) => $v !== null && $v !== ''));
                }
            }

            return $rules === [] ? false : \validator($input, $rules, $messages, $labels);
        });

        $form->pushField($guard);
        $form->ignore(self::COLUMN);
    }

    /** @return string[] */
    public static function mandatoryColumns(Form $form, array $input = []): array
    {
        return array_map(fn (Field $f) => $f->column(), self::mandatoryFields($form, $input));
    }

    /**
     * Mandatory fields for this input: fields outside any when() branch, plus
     * those whose every enclosing branch is shown for this input.
     *
     * @return Field[]
     */
    public static function mandatoryFields(Form $form, array $input = []): array
    {
        $fields = [];
        // Fields that declared when() branches, in form order, each with the
        // index of the next branch it still has to open.
        $parents = [];
        // One entry per open cascade group: is that branch shown?
        $branches = [];

        foreach ($form->fields() as $field) {
            if ($field instanceof Field\CascadeGroup) {
                $branches[] = self::branchIsShown(self::parentOf($field, $parents), $input);
                continue;
            }

            if ($field instanceof Field && is_string($field->column())) {
                $conditions = (function () {
                    return $this->conditions ?? [];
                })->call($field);
                if ($conditions !== []) {
                    $parents[] = ['field' => $field, 'column' => $field->column(), 'count' => count($conditions), 'next' => 0];
                }
            }

            if ($branches !== [] && self::closesCascadeGroup($field)) {
                array_pop($branches);
                continue;
            }

            if (!$field instanceof Field || !is_string($field->column()) || $field->column() === self::COLUMN) {
                continue;
            }

            if (in_array(false, $branches, true)) {
                continue;
            }

            // Relations and nested fields validate their own rows.
            if ($field instanceof Field\HasMany || $field instanceof Field\Embeds || $field instanceof Field\Table) {
                continue;
            }

            $state = (function () {
                $rules = $this->creationRules ?: $this->rules;
                if ($rules instanceof \Closure) {
                    $rules = $rules->call($this, $this->form);
                }
                if (is_string($rules)) {
                    $rules = explode('|', $rules);
                }

                return [(array) $rules, $this->attributes];
            })->call($field);

            [$rules, $attributes] = $state;

            if (!empty($attributes['disabled']) || !empty($attributes['readonly'])) {
                continue;
            }

            if (in_array('required', $rules, true) || !empty($attributes['required'])) {
                $fields[] = $field;
            }
        }

        return $fields;
    }

    /** CascadeGroup::end() closes its group with exactly this field. */
    private static function closesCascadeGroup($field): bool
    {
        if (!$field instanceof Field\Html) {
            return false;
        }

        return (function () {
            return $this->plain === true && $this->html === '</div>';
        })->call($field);
    }

    /**
     * The field whose when() opened this group. A column name alone is not an
     * identity: the same column can be a parent in several branches (e.g.
     * sub_feature per scope in OfficialMessageController). CanCascadeFields
     * pushes a field before its groups and its groups in index order, so the
     * parent is the latest field of that column still owing this index.
     */
    private static function parentOf(Field\CascadeGroup $group, array &$parents): ?array
    {
        [$column, $index] = (function () {
            return [$this->dependency['column'] ?? null, $this->dependency['index'] ?? null];
        })->call($group);

        for ($i = count($parents) - 1; $i >= 0; $i--) {
            if ($parents[$i]['column'] === $column && $parents[$i]['next'] === $index && $index < $parents[$i]['count']) {
                $parents[$i]['next']++;

                return ['field' => $parents[$i]['field'], 'column' => $column, 'index' => $index];
            }
        }

        return null;
    }

    private static function branchIsShown(?array $parent, array $input): bool
    {
        if ($parent === null) {
            return false;
        }
        ['field' => $field, 'column' => $column, 'index' => $index] = $parent;

        $condition = (function () use ($index) {
            return $this->conditions[$index] ?? null;
        })->call($field);
        if (!is_array($condition)) {
            return false;
        }

        $old = Arr::get($input, $column);
        if (is_array($old)) {
            $old = array_values(array_filter($old, fn ($v) => $v !== null && $v !== ''));
        }
        if ($old === null || $old === '') {
            return false;
        }

        $value = $condition['value'];
        $scalar = !is_array($old);
        $list = is_array($value);

        // CanCascadeFields::hitsCondition, minus its PHP warnings on a type mix
        // a browser cannot produce.
        switch ($condition['operator']) {
            case '=':
                return $old == $value;
            case '!=':
                return $old != $value;
            case '>':
                return $scalar && $old > $value;
            case '<':
                return $scalar && $old < $value;
            case '>=':
                return $scalar && $old >= $value;
            case '<=':
                return $scalar && $old <= $value;
            case 'in':
                return $list && in_array($old, $value);
            case 'notIn':
                return $list && !in_array($old, $value);
            case 'has':
                return !$scalar && in_array($value, $old);
            case 'oneIn':
                return !$scalar && $list && count(array_intersect($value, $old)) >= 1;
            case 'oneNotIn':
                return !$scalar && $list && count(array_intersect($value, $old)) == 0;
            default:
                return false;
        }
    }

    public static function isCreate(Form $form): bool
    {
        return request()->isMethod('POST') && !$form->model()->exists;
    }
}

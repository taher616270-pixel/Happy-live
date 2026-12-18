<?php

namespace App\Admin\Fields\Concerns;

use Encore\Admin\Admin;

/**
 * The "Choose" modal of belongsTo() / belongsToMany(), wired to the panel kit's grid.
 *
 * The vendor script loads the picker once and then catches the clicks of laravel-admin's own pager (`.page-item a`) and the submit of its own
 * filter form (`.box-header form`). The panel's grids draw the kit's pager (`.pnl-pager`) and search-and-filter bar (`.pnl-find`) instead, so
 * neither was caught: a page link or the filter form went to the address on its own - `_handle_selectable_?page=2`, without the `selectable`
 * and `args` the executor reads - and the panel answered 403. The kit's links and form now carry
 * those two (GridFind::listUrl / kept), and this makes the modal load them the way it loads the first page.
 *
 * The vendor script is kept as it is and patched, so a change in it is not copied here; an edit that no longer finds its text throws
 * (the form would otherwise silently go back to the 403), and Tests\Feature\Rbac\AdminSelectablePagerKeepsItsArgsTest compares the result.
 */
trait OpensItsPickerOnTheKit
{
    protected function addScript()
    {
        $at = count(Admin::$script);

        parent::addScript();

        foreach (array_keys(array_slice(Admin::$script, $at, null, true)) as $i) {
            Admin::$script[$i] = self::patchPickerScript((string) Admin::$script[$i]);
        }

        return $this;
    }

    public static function patchPickerScript(string $script): string
    {
        $edits = [
            "'.page-item a, .filter-box a'" => "'.page-item a, .filter-box a, .pnl-pager a, .pnl-find a'",
            "'.box-header form'" => "'.box-header form, .pnl-find__panel'",
            "\$(this).attr('action')+'&'+\$(this).serialize()" => "\$(this).attr('action').split('?')[0]+'?'+\$(this).serialize()",
        ];

        foreach ($edits as $from => $to) {
            if (! str_contains($script, $from)) {
                throw new \LogicException("The picker modal script of laravel-admin changed: [{$from}] is gone, so the kit's pager and filter form are no longer wired. Update " . self::class . '.');
            }

            $script = str_replace($from, $to, $script);
        }

        return $script;
    }
}

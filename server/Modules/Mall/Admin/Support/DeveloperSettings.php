<?php

namespace Modules\Mall\Admin\Support;

use Encore\Admin\Form;

/**
 * The one collapsed "Developer settings" block (feature key + extra JSON)
 * shared by every form that exposes them. Field names and save path are the
 * caller's own — this only owns the wrapper, the note and the layout.
 */
class DeveloperSettings
{
    public static function add(Form $form, bool $hasKey, bool $hasKeyJson): void
    {
        if (!$hasKey && !$hasKeyJson) {
            return;
        }

        $form->html(view('mall::partials.developer-settings-open')->render())->plain();

        if ($hasKey) {
            $form->text('key', __('feature key'))->help(__('feature key help'));
        }
        if ($hasKeyJson) {
            $form->keyValue('key_json', __('extra data (JSON)'))->help(__('extra data json help'));
        }

        $form->html('</div></details>')->plain();
    }
}

<?php

namespace App\Admin\Fields;

use Encore\Admin\Form\Field;

/**
 * The upload fields of laravel-admin (file, image, multipleFile, multipleImage) drawn as the kit file-field (form engine, design:
 * the panel kit, color-file-fields/SPEC.md) instead of bootstrap-fileinput: a drop zone, the current files as thumbs or rows, and - when the
 * screen made the field removable() - a remove button that sends laravel-admin's own delete request (the deleteUrl / deleteExtraData fileinput
 * used to send), so the server side is unchanged. The view is resources/views/vendor/admin/form/file.blade.php.
 */
trait RendersUploadOnTheKit
{
    public function render()
    {
        if (! $this->shouldRender()) {
            return '';
        }

        $this->setupDefaultOptions();
        if (! empty($this->value)) {
            unset($this->attributes['required']);   // an edit keeps the stored file when none is chosen
        }

        $multiple = $this instanceof \Encore\Admin\Form\Field\MultipleFile;
        $files = [];
        foreach (array_values(array_filter($multiple ? (array) $this->value : [$this->value])) as $index => $path) {
            $delete = $this->fileActionSettings['showRemove'] && isset($this->options['deleteUrl'])
                ? ['url' => $this->options['deleteUrl'], 'data' => $this->options['deleteExtraData'] + ['key' => $index]]
                : null;
            $files[] = ['url' => $this->objectUrl(is_array($path) && $this->pathColumn ? ($path[$this->pathColumn] ?? null) : $path), 'delete' => $delete];
        }

        $this->addVariables([
            'kitFiles' => $files,
            'kitImage' => $this instanceof \Encore\Admin\Form\Field\Image || $this instanceof \Encore\Admin\Form\Field\MultipleImage,
            'kitMultiple' => $multiple,
            'kitAccept' => $this->attributes['accept'] ?? null,
        ]);

        return Field::render();
    }
}

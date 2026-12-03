<?php

namespace App\Admin\Fields;

use App\Services\Media\MediaFormats;
use App\Services\Media\MediaUploader;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\File\UploadedFile as BaseUploadedFile;

/**
 * The stored name of every laravel-admin upload field.
 *
 * Encore names a stored file after the client's original name, a name()
 * closure, or uniqueName()'s md5 + client extension. Uploads are served from
 * public storage on the panel's own domain with a Content-Type taken from the
 * extension, so whichever of those the screen picked, an .svg or .html upload
 * ran as a page in the admin's origin. Here the extension comes from the bytes
 * (MediaUploader::storedName) and the screen no longer gets a say.
 *
 * A file that is not media is refused by the field's validation rules, not at
 * naming time: Form saves field by field, and each field writes its new file
 * and deletes the old one before the next field runs, so a refusal there left
 * earlier fields' old files deleted and their replacements orphaned while the
 * row rolled back.
 */
trait NamesUploadsByContent
{
    public function getStoreName($file)
    {
        if (! $file instanceof BaseUploadedFile) {
            return $file;
        }

        $column = is_array($this->column) ? implode('_', $this->column) : (string) $this->column;

        return MediaUploader::storedName(self::asUploadedFile($file), Str::slug($column, '_') . '_');
    }

    public function getRules()
    {
        $rules = parent::getRules() ?: [];
        if (! is_array($rules)) {
            $rules = [$rules];
        }

        $rules[] = static function (string $attribute, $value, \Closure $fail): void {
            if (! $value instanceof BaseUploadedFile) {
                return;
            }
            $value = self::asUploadedFile($value);
            if (! $value->isValid() || MediaUploader::extensionFor($value) === null) {
                $fail(__(MediaFormats::refusal()));
            }
        };

        return $rules;
    }

    private static function asUploadedFile(BaseUploadedFile $file): UploadedFile
    {
        return $file instanceof UploadedFile ? $file : UploadedFile::createFromBase($file);
    }
}

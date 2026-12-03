<?php

namespace Modules\Profile\PersonalData\Admin\Fields;

use App\Admin\Fields\Image;
use Modules\Profile\PersonalData\Support\FlagLibrary;

/**
 * The flag upload of the Countries page ($form->countryFlag()). Replacing or clearing a flag deletes the old file, as every upload field does,
 * except the bundled flags (images/flags/<iso>.svg): those are shared files the library and the other countries' defaults use, not an upload
 * of the panel, and are never deleted from here.
 */
class FlagImage extends Image
{
    public function destroy()
    {
        if (self::isBundled((string) $this->original)) {
            return;
        }

        parent::destroy();
    }

    public static function isBundled(string $path): bool
    {
        return (bool) preg_match('~^' . preg_quote(FlagLibrary::DIR, '~') . '/[A-Za-z0-9_-]+\.svg$~D', $path);
    }
}

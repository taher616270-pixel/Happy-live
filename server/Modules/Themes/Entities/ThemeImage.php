<?php

declare(strict_types=1);

namespace Modules\Themes\Entities;

use Illuminate\Database\Eloquent\Model;

/** One picture of a theme: a slot (`header_image`) in one look (`light` or `dark`). */
class ThemeImage extends Model
{
    protected $table = 'f_themes__theme_images';

    protected $fillable = ['theme_id', 'slot', 'mode', 'path'];
}

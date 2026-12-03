<?php

declare(strict_types=1);

namespace Modules\Themes\Entities;

use Illuminate\Database\Eloquent\Model;

/** The look a theme picked for one point (a page a feature declared). */
class ThemeLook extends Model
{
    protected $table = 'f_themes__theme_looks';

    protected $fillable = ['theme_id', 'point', 'look_id'];
}

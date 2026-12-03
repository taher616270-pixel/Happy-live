<?php

declare(strict_types=1);

namespace Modules\Themes\Entities;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One named theme: a look per page. */
class Theme extends Model
{
    protected $table = 'f_themes__themes';

    protected $fillable = ['name'];

    public function images(): HasMany
    {
        return $this->hasMany(ThemeImage::class, 'theme_id');
    }

    public function looks(): HasMany
    {
        return $this->hasMany(ThemeLook::class, 'theme_id');
    }
}

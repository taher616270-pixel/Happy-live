<?php

namespace Modules\AnimatedMedia\Enums;

use Modules\AnimatedMedia\Support\AnimatedMedia;
use Modules\AnimatedMedia\Support\AnimatedTypes;

enum ImageType: string
{
    case Svga  = 'svga';
    case Alpha = 'alpha';
    case Vap   = 'vap';
    case Image = 'image';

    public function label(): string
    {
        return match($this) {
            self::Svga  => 'svga',
            self::Alpha => 'alpha',
            self::Vap   => 'vap',
            self::Image => AnimatedMedia::label(AnimatedMedia::IMAGE),
        };
    }

    public static function options(): array
    {
        return AnimatedMedia::formOptions([AnimatedTypes::SVGA, AnimatedTypes::ALPHA, AnimatedTypes::VAP, AnimatedMedia::IMAGE], self::Image->value);
    }
}

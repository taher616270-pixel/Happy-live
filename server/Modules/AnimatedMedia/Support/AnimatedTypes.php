<?php

namespace Modules\AnimatedMedia\Support;

/** The type strings the animation columns (`image_type`, `*_type`) store; the values are the ones the apps already read. */
final class AnimatedTypes
{
    public const SVGA = 'svga';
    public const VAP = 'vap';
    public const ALPHA = 'alpha';
    public const PAG = 'pag';
    public const LOTTIE = 'lottie';

    /** Types whose underlying container is mp4 (plain mp4 is the base's). */
    public const MP4_FAMILY = [self::VAP, self::ALPHA];
}

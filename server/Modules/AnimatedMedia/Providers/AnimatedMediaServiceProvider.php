<?php

declare(strict_types=1);

namespace Modules\AnimatedMedia\Providers;

use App\Admin\Support\GridImage;
use App\Services\Media\MediaFormats;
use Illuminate\Support\ServiceProvider;
use Modules\AnimatedMedia\Support\AnimatedTypes;
use Modules\AnimatedMedia\Support\AnimationDetector;

/**
 * The animation formats of the panel and its uploads as a small shared feature: svga, VAP and alpha video, and pag. The base knows images,
 * plain mp4 and animated webp; what it plugs into here is the base's MediaFormats (the content detectors and the mp4 refiner, the stored
 * extension and the upload mime of each type), GridImage (the extensions and the markup a product picture of each kind draws), and the
 * panel page (the web player, its stylesheet and the SVGA preview, which load after the panel's own bundles).
 */
final class AnimatedMediaServiceProvider extends ServiceProvider
{
    public const SLUG = 'animated_media';

    public function register(): void
    {
        $this->app->bind(\App\Contracts\AnimatedMediaPort::class, \Modules\AnimatedMedia\Support\AnimatedMediaBinding::class);
    }

    public function boot(): void
    {
        $this->loadViewsFrom(module_path('AnimatedMedia', 'Resources/views'), self::SLUG);
        $this->loadTranslationsFrom(module_path('AnimatedMedia', 'Resources/lang'), self::SLUG);
        $this->loadJsonTranslationsFrom(module_path('AnimatedMedia', 'Resources/lang'));

        MediaFormats::detector(AnimationDetector::detect(...));
        MediaFormats::mp4Refiner(AnimationDetector::refineMp4(...));
        MediaFormats::type(AnimatedTypes::SVGA, 'svga', 'application/x-svga', 'SVGA', 10, uploadOnly: true);
        MediaFormats::type(AnimatedTypes::VAP, 'mp4', 'video/mp4', 'VAP', 10);
        MediaFormats::type(AnimatedTypes::ALPHA, 'mp4', 'video/mp4', 'Alpha', 10);
        MediaFormats::type(AnimatedTypes::PAG, 'pag', 'application/x-pag', 'PAG', MediaFormats::RANK_AFTER_WEBP, uploadOnly: true);
        MediaFormats::type(AnimatedTypes::LOTTIE, 'json', 'application/json', 'Lottie', MediaFormats::RANK_AFTER_WEBP, uploadOnly: true);

        // a product picture: svga plays in the panel; vap is a video; pag has no web player, so its poster (when the caller has one) is drawn
        // a picture beyond the 12 that play at once waits as its poster (when the caller has one) or as its first frame, never as an empty stage
        GridImage::register(AnimatedTypes::SVGA, ['svga', 'zz'], static fn (string $cls, string $safe, ?string $poster): string => '<span class="' . $cls . ' pnl-pi--svga" data-preview-svga="' . $safe . '" data-anim="svga" data-autoplay="1" data-src="' . $safe . '" title="' . e(__('Open full size')) . '">'
            . '<span class="pnl-anim__stage">' . (trim((string) $poster) !== '' ? '<img class="pnl-anim__poster" src="' . e(trim((string) $poster)) . '" alt="" loading="lazy">' : '') . '</span></span>', static function (string $uniqueId, string $url, int $w, int $h, int $r, string $objectFit): string {
                $model = 'this' . $uniqueId;   // the id the web player (animated-media.js) starts from data-url
                if ($objectFit !== 'cover') {
                    return "<div class='rtlSvga svga-player pnl-img pnl-img--contain' data-url='$url' id='$model' style='--w:{$w}px;--h:{$h}px;--r:{$r}px'></div>";
                }

                return "<div class='rtlSvga svga-player pnl-img' data-url='$url' id='$model' style='--w:{$w}px;--h:{$h}px'></div>";
            });
        GridImage::register(GridImage::KIND_VIDEO, [AnimatedTypes::VAP]);
        GridImage::register(AnimatedTypes::PAG, [AnimatedTypes::PAG], static function (string $cls, string $safe, ?string $poster): string {
            $posterUrl = $poster === null ? '' : trim($poster);

            return '<span class="' . $cls . ' pnl-pi--pag" data-anim="pag">'
                . ($posterUrl !== '' ? '<img src="' . e($posterUrl) . '" alt="" loading="lazy">' : '')
                . '<b class="pnl-pi__tag">' . e(__('pag')) . '</b></span>';
        });
    }
}

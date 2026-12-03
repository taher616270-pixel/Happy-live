<?php

declare(strict_types=1);

namespace App\Contracts;

use Illuminate\Http\UploadedFile;

/**
 * PORT (features -> base): the animation kinds of an upload. The base knows still pictures only (png, jpg, gif, webp); the feature
 * `animated_media` binds the real one from its provider (svga, vap, alpha, pag, mp4) over the NullAnimatedMedia the base falls back to.
 * A base without it offers `image` alone, tells a file `image` or `unknown`, and previews a still picture.
 */
interface AnimatedMediaPort
{
    /** @return list<string> the kinds a field can hold; `image` alone in a base without the feature */
    public function types(): array;

    /** What the file IS, told by its bytes: one of types(), or `unknown`. */
    public function detect(UploadedFile|string $file): string;

    /**
     * The options of an animation-type select, [stored value => label].
     *
     * @param list<string>|null $only
     * @return array<string, string>
     */
    public function formOptions(?array $only = null, string $imageKey = 'png'): array;

    /** The markup that previews an upload field: the picture, or the animation played; the empty string when there is nothing to show. */
    public function preview(string $field, ?string $url = null, ?string $type = null): string;
}

<?php

declare(strict_types=1);

namespace Modules\Themes\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * The one file a theme can carry in its header slot ("the header file"): a Lottie animation (JSON), a picture (png, jpg, webp: an animated WebP moves) or a still SVG.
 * The kind is read from the CONTENT, never from the name the file arrived with: an SVG called `a.png` is judged as an SVG.
 *
 * Nothing here limits the look of a file; it only refuses what could do harm or what the app cannot play:
 *  - Lottie: no expressions (code), no effects, no images or fonts (nothing that is fetched or embedded), a sane size, length and layer count.
 *  - SVG: still only (an animated one says so and is refused: use a Lottie), no script, no event handler, no foreignObject, no external link, no DTD.
 *  - Pictures: the ceilings the panel's own icons have (2 MB, four million pixels).
 */
final class HeaderFile
{
    public const LOTTIE_MAX_BYTES = 300 * 1024;
    public const SVG_MAX_BYTES = 200 * 1024;
    public const LOTTIE_MAX_SECONDS = 20;
    public const LOTTIE_MAX_LAYERS = 100;
    public const IMAGE_MAX_PIXELS = 4_000_000;

    /** A `url(` that does not point to an id of the same file: a link to the outside (or a data URI), in a style, a `<style>` or any attribute. The quantifiers are possessive: `url( #g)` is an own id. */
    private const EXTERNAL_URL = '/url\s*\(\s*+["\']?+(?!#)/i';

    /** The elements that move a picture on their own. */
    private const ANIMATED_ELEMENTS = ['animate', 'animatetransform', 'animatemotion', 'set', 'discard'];

    /** The elements that run code or pull something from outside. */
    private const UNSAFE_ELEMENTS = ['script', 'foreignobject', 'iframe', 'embed', 'object', 'audio', 'video', 'handler', 'listener'];

    /** @return array{kind:string,ext:string} `lottie`/`json`, `svg`/`svg` or `image`/the extension of the picture */
    public static function inspect(UploadedFile $file): array
    {
        $path = (string) $file->getRealPath();
        $head = ltrim((string) @file_get_contents($path, false, null, 0, 512), "\xEF\xBB\xBF \t\r\n");
        if (str_starts_with($head, '{')) {
            self::lottie($path);

            return ['kind' => 'lottie', 'ext' => 'json'];
        }
        if (str_starts_with($head, '<')) {
            self::svg($path);

            return ['kind' => 'svg', 'ext' => 'svg'];
        }
        self::image($file);

        return ['kind' => 'image', 'ext' => (string) $file->extension()];
    }

    private static function fail(string $key): never
    {
        throw ValidationException::withMessages(['image' => __('themes::admin.' . $key)]);
    }

    private static function image(UploadedFile $file): void
    {
        Validator::make(['image' => $file], ['image' => ['required', 'file', 'mimes:png,jpg,jpeg,webp', 'max:2048', function (string $attribute, mixed $value, \Closure $fail): void {
            [$width, $height] = @getimagesize($value->getRealPath()) ?: [0, 0];
            if ($width <= 0 || $height <= 0 || $width * $height > self::IMAGE_MAX_PIXELS) {
                $fail(__('themes::admin.image_invalid'));
            }
        }]])->validate();
    }

    private static function lottie(string $path): void
    {
        if ((int) @filesize($path) > self::LOTTIE_MAX_BYTES) {
            self::fail('header_lottie_invalid');
        }
        $json = json_decode((string) file_get_contents($path), true, 64);
        if (! is_array($json)) {
            self::fail('header_lottie_invalid');
        }
        foreach (['v', 'fr', 'ip', 'op', 'w', 'h', 'layers'] as $key) {
            if (! isset($json[$key])) {
                self::fail('header_lottie_invalid');
            }
        }
        [$fr, $ip, $op, $w, $h] = [$json['fr'], $json['ip'], $json['op'], $json['w'], $json['h']];
        if (! is_numeric($fr) || ! is_numeric($ip) || ! is_numeric($op) || ! is_numeric($w) || ! is_numeric($h) || ! is_array($json['layers'])) {
            self::fail('header_lottie_invalid');
        }
        $seconds = ($op - $ip) / max((float) $fr, 0.0001);
        if ($fr < 1 || $fr > 60 || $op <= $ip || $seconds > self::LOTTIE_MAX_SECONDS || $w < 1 || $w > 4000 || $h < 1 || $h > 4000
            || $json['layers'] === [] || count($json['layers']) > self::LOTTIE_MAX_LAYERS) {
            self::fail('header_lottie_invalid');
        }
        // an asset that is a picture is fetched or embedded; a pre-composition (layers, no file) is fine
        foreach ((array) ($json['assets'] ?? []) as $asset) {
            if (is_array($asset) && (isset($asset['p']) || isset($asset['u']) || isset($asset['e']))) {
                self::fail('header_lottie_forbidden');
            }
        }
        if (! empty($json['fonts'])) {
            self::fail('header_lottie_forbidden');
        }
        self::walkLottie($json);
    }

    /** An expression is a string under `x`; an effect list is `ef`; a layer of type 2 (picture) or 5 (text) needs a file or a font. */
    private static function walkLottie(array $node): void
    {
        foreach ($node as $key => $value) {
            if ($key === 'x' && is_string($value)) {
                self::fail('header_lottie_forbidden');
            }
            if ($key === 'ef') {
                self::fail('header_lottie_forbidden');
            }
            if ($key === 'ty' && ($value === 2 || $value === 5)) {
                self::fail('header_lottie_forbidden');
            }
            if (is_array($value)) {
                self::walkLottie($value);
            }
        }
    }

    private static function svg(string $path): void
    {
        if ((int) @filesize($path) > self::SVG_MAX_BYTES) {
            self::fail('header_svg_unsafe');
        }
        $raw = (string) file_get_contents($path);
        if (preg_match('/<!\s*(DOCTYPE|ENTITY)/i', $raw) === 1) {
            self::fail('header_svg_unsafe');
        }
        $previous = libxml_use_internal_errors(true);
        $dom = new \DOMDocument();
        $loaded = $dom->loadXML($raw, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if ($loaded === false || $dom->documentElement === null || strtolower($dom->documentElement->localName) !== 'svg') {
            self::fail('header_svg_unsafe');
        }

        $animated = false;
        $unsafe = false;
        $xpath = new \DOMXPath($dom);
        // a processing instruction (the xml-stylesheet one) pulls a file from outside, before or after the root; the xml declaration is not one
        if (($xpath->query('//processing-instruction()') ?: [])->length > 0) {
            $unsafe = true;
        }
        foreach ($xpath->query('//*') ?: [] as $element) {
            $name = strtolower((string) $element->localName);
            if (in_array($name, self::ANIMATED_ELEMENTS, true)) {
                $animated = true;
            }
            if (in_array($name, self::UNSAFE_ELEMENTS, true)) {
                $unsafe = true;
            }
            if ($name === 'style') {
                [$cssAnimated, $cssUnsafe] = self::css((string) $element->textContent);
                $animated = $animated || $cssAnimated;
                $unsafe = $unsafe || $cssUnsafe;
            }
            foreach ($element->attributes ?? [] as $attribute) {
                $attr = strtolower($attribute->nodeName);
                $value = trim($attribute->nodeValue ?? '');
                if (str_starts_with($attr, 'on')) {
                    $unsafe = true;
                }
                // any attribute can carry a `url(...)` (fill, stroke, filter, mask, clip-path, marker...): only a link to something of this very file (`#id`) is allowed
                if (preg_match(self::EXTERNAL_URL, $value) === 1) {
                    $unsafe = true;
                }
                if ($attr === 'style') {
                    [$cssAnimated, $cssUnsafe] = self::css($value);
                    $animated = $animated || $cssAnimated;
                    $unsafe = $unsafe || $cssUnsafe;
                }
                if (($attr === 'href' || str_ends_with($attr, ':href')) && ! str_starts_with($value, '#') && preg_match('#^data:image/(png|jpeg|webp);base64,#i', $value) !== 1) {
                    $unsafe = true;
                }
            }
        }
        if ($animated) {
            self::fail('header_svg_animated');
        }
        if ($unsafe) {
            self::fail('header_svg_unsafe');
        }
    }

    /** @return array{0:bool,1:bool} [it animates, it pulls or runs something] */
    private static function css(string $css): array
    {
        $animated = preg_match('/@keyframes|animation|transition/i', $css) === 1;
        $unsafe = preg_match('/@import|expression\s*\(/i', $css) === 1 || preg_match(self::EXTERNAL_URL, $css) === 1;

        return [$animated, $unsafe];
    }
}

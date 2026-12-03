<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Reads a file offered as an app icon and answers the bytes to keep, or refuses it. The kind is decided by the file's first bytes, never by its name
 * or the type the request claims; the picture must be a square inside the limits the icon declared; an animated picture is refused; an svg is rebuilt
 * from an allowlist of shape elements and attributes (nothing a viewer could run or fetch survives).
 */
final class AppIconFile
{
    public const MIN_SIDE = 96;

    public const MAX_SIDE = 512;

    /** a vector has no pixels, but a size it states is bounded: a width of 1e12 is not an icon */
    public const MAX_SVG_SIDE = 4096;

    private const SVG_ELEMENTS = ['svg', 'g', 'path', 'rect', 'circle', 'ellipse', 'line', 'polyline', 'polygon', 'defs', 'clipPath', 'mask', 'linearGradient', 'radialGradient', 'stop'];

    private const SVG_ATTRIBUTES = [
        'xmlns', 'version', 'viewBox', 'width', 'height', 'preserveAspectRatio', 'd', 'points', 'x', 'y', 'rx', 'ry', 'cx', 'cy', 'r', 'x1', 'y1', 'x2', 'y2',
        'transform', 'fill', 'stroke', 'stroke-width', 'stroke-linecap', 'stroke-linejoin', 'stroke-miterlimit', 'opacity', 'fill-opacity', 'stroke-opacity',
        'fill-rule', 'clip-rule', 'offset', 'stop-color', 'stop-opacity', 'id', 'clip-path', 'mask', 'gradientUnits', 'gradientTransform', 'clipPathUnits',
        'maskUnits', 'fx', 'fy',
    ];

    /**
     * @param  list<string>  $formats  the formats the icon allows
     * @param  array{0:int,1:int}|null  $ratio  [w, h]: a bitmap must be w:h (within 1%) and $minWidth..$maxWidth wide, instead of a square of 96..512; an svg is not taken
     * @return array{ext:string,mime:string,bytes:string,width:int,height:int}
     *
     * @throws \InvalidArgumentException  the message is the reason (English, for the log; the panel shows a translated line by code)
     */
    public static function inspect(string $raw, array $formats, int $maxKb, ?array $ratio = null, ?int $minWidth = null, ?int $maxWidth = null): array
    {
        if ($raw === '' || strlen($raw) > $maxKb * 1024) {
            throw new \InvalidArgumentException('too_large');
        }
        $kind = self::kind($raw);
        if ($kind === null || ! in_array($kind, $formats, true)) {
            throw new \InvalidArgumentException('format');
        }
        if ($kind === 'svg' && $ratio !== null) {
            throw new \InvalidArgumentException('format');
        }
        if ($kind === 'svg') {
            [$clean, $w, $h] = self::cleanSvg($raw);

            return ['ext' => 'svg', 'mime' => 'image/svg+xml', 'bytes' => $clean, 'width' => $w, 'height' => $h];
        }
        $raw = $kind === 'png' ? self::pngPicture($raw) : self::webpPicture($raw);
        $info = @getimagesizefromstring($raw);
        if ($info === false) {
            throw new \InvalidArgumentException('unreadable');
        }
        [$w, $h] = [(int) $info[0], (int) $info[1]];
        if ($ratio !== null) {
            // |w/h - rw/rh| <= 1% of rw/rh, in whole numbers: 100 * |w*rh - h*rw| <= h*rw
            if ($h < 1 || 100 * abs($w * $ratio[1] - $h * $ratio[0]) > $h * $ratio[0]) {
                throw new \InvalidArgumentException('ratio');
            }
            if ($w < ($minWidth ?? self::MIN_SIDE) || $w > ($maxWidth ?? self::MAX_SIDE) || $w * $h > \App\Features\AppIconsSpec::MAX_PIXELS) {
                throw new \InvalidArgumentException('size');
            }
        } elseif ($w !== $h || $w < self::MIN_SIDE || $w > self::MAX_SIDE) {
            throw new \InvalidArgumentException('size');
        }

        return ['ext' => $kind, 'mime' => $kind === 'png' ? 'image/png' : 'image/webp', 'bytes' => $raw, 'width' => $w, 'height' => $h];
    }

    /**
     * The picture of a png and nothing else: the chunks are walked from the signature to IEND (an animation control chunk anywhere is refused) and
     * whatever follows IEND is dropped, so a file that is a png and something else too is kept as the png only.
     */
    private static function pngPicture(string $raw): string
    {
        $length = strlen($raw);
        for ($at = 8; $at + 12 <= $length;) {
            $size = (int) unpack('N', substr($raw, $at, 4))[1];
            $type = substr($raw, $at + 4, 4);
            if ($type === 'acTL' || $type === 'fcTL' || $type === 'fdAT') {
                throw new \InvalidArgumentException('animated');
            }
            $at += 12 + $size;
            if ($type === 'IEND') {
                return substr($raw, 0, $at);
            }
        }

        throw new \InvalidArgumentException('unreadable');
    }

    /** the picture of a webp: the chunks inside the RIFF size are walked (animation flag of VP8X, ANIM, ANMF refused) and anything after it is dropped */
    private static function webpPicture(string $raw): string
    {
        $end = 8 + (int) unpack('V', substr($raw, 4, 4))[1];
        if ($end > strlen($raw)) {
            throw new \InvalidArgumentException('unreadable');
        }
        $raw = substr($raw, 0, $end);
        for ($at = 12; $at + 8 <= $end;) {
            $type = substr($raw, $at, 4);
            $size = (int) unpack('V', substr($raw, $at + 4, 4))[1];
            if ($type === 'ANIM' || $type === 'ANMF' || ($type === 'VP8X' && $size >= 1 && (ord($raw[$at + 8]) & 0x02) !== 0)) {
                throw new \InvalidArgumentException('animated');
            }
            $at += 8 + $size + ($size & 1);
        }

        return $raw;
    }

    /** png / webp / svg by the first bytes, or null */
    public static function kind(string $raw): ?string
    {
        if (str_starts_with($raw, "\x89PNG\r\n\x1a\n")) {
            return 'png';
        }
        if (strlen($raw) > 12 && str_starts_with($raw, 'RIFF') && substr($raw, 8, 4) === 'WEBP') {
            return 'webp';
        }
        $head = ltrim(substr($raw, 0, 400), "\xEF\xBB\xBF \t\r\n");
        if (str_starts_with($head, '<svg') || (str_starts_with($head, '<?xml') && str_contains($head, '<svg'))) {
            return 'svg';
        }

        return null;
    }

    /** @return array{0:string,1:int,2:int} the rebuilt svg, its width and height (the viewBox when the sides are not stated) */
    private static function cleanSvg(string $raw): array
    {
        if (preg_match('/<!(DOCTYPE|ENTITY)/i', $raw) === 1) {
            throw new \InvalidArgumentException('svg_unsafe');
        }
        $prev = libxml_use_internal_errors(true);
        try {
            $doc = new \DOMDocument();
            if (! $doc->loadXML($raw, LIBXML_NONET | LIBXML_NOBLANKS) || $doc->documentElement === null || $doc->documentElement->localName !== 'svg') {
                throw new \InvalidArgumentException('unreadable');
            }
            $out = new \DOMDocument('1.0', 'UTF-8');
            $root = self::copy($doc->documentElement, $out);
            $out->appendChild($root);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($prev);
        }
        $root->setAttribute('xmlns', 'http://www.w3.org/2000/svg');
        $box = preg_split('/[\s,]+/', trim((string) $root->getAttribute('viewBox'))) ?: [];
        $w = (float) ($root->getAttribute('width') !== '' ? $root->getAttribute('width') : ($box[2] ?? 0));
        $h = (float) ($root->getAttribute('height') !== '' ? $root->getAttribute('height') : ($box[3] ?? 0));
        if ($w <= 0 || $h <= 0 || $w > self::MAX_SVG_SIDE || abs($w - $h) > 0.001) {
            throw new \InvalidArgumentException('size');
        }

        return [(string) $out->saveXML(), (int) round($w), (int) round($h)];
    }

    private static function copy(\DOMElement $from, \DOMDocument $into): \DOMElement
    {
        if (! in_array($from->localName, self::SVG_ELEMENTS, true) || ($from->namespaceURI !== null && $from->namespaceURI !== 'http://www.w3.org/2000/svg')) {
            throw new \InvalidArgumentException('svg_unsafe');
        }
        $to = $into->createElementNS('http://www.w3.org/2000/svg', $from->localName);
        foreach (iterator_to_array($from->attributes) as $attr) {
            if ($attr->prefix !== '' && $attr->prefix !== null || ! in_array($attr->name, self::SVG_ATTRIBUTES, true)) {
                if ($attr->name === 'xmlns' || $attr->prefix === 'xmlns') {
                    continue;
                }
                throw new \InvalidArgumentException('svg_unsafe');
            }
            $value = trim($attr->value);
            if (preg_match('/url\s*\(/i', $value) === 1 && preg_match('/^url\(#[A-Za-z0-9_-]+\)$/D', $value) !== 1) {
                throw new \InvalidArgumentException('svg_unsafe');
            }
            if (preg_match('/javascript:|data:|@import|<|&#/i', $value) === 1) {
                throw new \InvalidArgumentException('svg_unsafe');
            }
            $to->setAttribute($attr->name, $value);
        }
        foreach ($from->childNodes as $child) {
            if ($child instanceof \DOMElement) {
                $to->appendChild(self::copy($child, $into));
            } elseif (! $child instanceof \DOMText || trim($child->data) !== '') {
                throw new \InvalidArgumentException('svg_unsafe');
            }
        }

        return $to;
    }
}

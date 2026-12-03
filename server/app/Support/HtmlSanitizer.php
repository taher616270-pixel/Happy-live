<?php

namespace App\Support;

/**
 * The one HTML sanitizer of the base: what an admin types into a public page (Settings > Pages, the custom pages feature) is HTML by the
 * owner's decision, and it is shown to anyone on /page/{name}, so it is cleaned when it is SAVED and again when it is shown.
 *
 * An allow-list, not a block-list: a tag that is not listed is unwrapped (its text stays), a script / style / frame / object / form / svg
 * is removed with everything inside, every attribute that is not listed goes (so every on*= handler and every style), and a link or an image
 * keeps its address only when the address is http(s) (mailto: and tel: for a link) or relative - a `javascript:` address is read after the
 * browser's own unescaping (entities, tabs, line breaks, control characters), so "java&#9;script:" is caught too. A text with no markup is
 * returned as it is.
 */
final class HtmlSanitizer
{
    private const ALLOWED = [
        'p', 'br', 'hr', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'ul', 'ol', 'li', 'dl', 'dt', 'dd', 'strong', 'b', 'em', 'i', 'u', 's', 'strike',
        'small', 'sub', 'sup', 'mark', 'blockquote', 'pre', 'code', 'span', 'div', 'section', 'article', 'header', 'footer', 'a', 'img',
        'table', 'thead', 'tbody', 'tfoot', 'tr', 'th', 'td', 'caption', 'figure', 'figcaption', 'abbr', 'cite', 'q', 'center',
    ];

    /** removed together with everything inside */
    private const DROPPED = [
        'script', 'style', 'iframe', 'frame', 'frameset', 'object', 'embed', 'applet', 'noscript', 'template', 'svg', 'math', 'form', 'input',
        'button', 'textarea', 'select', 'option', 'link', 'meta', 'base', 'title', 'head', 'xmp', 'plaintext', 'audio', 'video', 'source',
        'track', 'canvas', 'dialog', 'portal', 'noembed', 'noframes',
    ];

    private const ATTRIBUTES = [
        '*' => ['class', 'dir', 'lang', 'title'],
        'a' => ['href', 'target', 'rel'],
        'img' => ['src', 'alt', 'width', 'height'],
        'td' => ['colspan', 'rowspan'],
        'th' => ['colspan', 'rowspan'],
    ];

    private const LINK_SCHEMES = ['http', 'https', 'mailto', 'tel'];

    private const IMAGE_SCHEMES = ['http', 'https'];

    public static function clean(?string $html): string
    {
        $html = (string) $html;
        // a text with no markup carries nothing to clean
        if ($html === '' || preg_match('/<[a-z!\/?]/i', $html) !== 1) {
            return $html;
        }

        $previous = libxml_use_internal_errors(true);
        try {
            $doc = new \DOMDocument('1.0', 'UTF-8');
            $doc->loadHTML('<?xml encoding="UTF-8"><body><div>' . $html . '</div></body>', LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);
            $root = $doc->getElementsByTagName('div')->item(0);
            if (! $root instanceof \DOMElement) {
                return '';
            }
            self::walk($root);

            $out = '';
            foreach (iterator_to_array($root->childNodes) as $child) {
                $out .= $doc->saveHTML($child);
            }

            return $out;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    private static function walk(\DOMNode $parent): void
    {
        foreach (iterator_to_array($parent->childNodes) as $node) {
            if ($node instanceof \DOMText) {
                continue;
            }
            if (! $node instanceof \DOMElement) {
                $parent->removeChild($node);   // a comment (conditional comments too), a CDATA section, a processing instruction

                continue;
            }

            $tag = strtolower($node->tagName);
            if (in_array($tag, self::DROPPED, true)) {
                $parent->removeChild($node);

                continue;
            }

            self::walk($node);

            if (! in_array($tag, self::ALLOWED, true)) {
                while ($node->firstChild !== null) {
                    $parent->insertBefore($node->firstChild, $node);
                }
                $parent->removeChild($node);

                continue;
            }

            self::attributes($node, $tag);
        }
    }

    private static function attributes(\DOMElement $el, string $tag): void
    {
        $allowed = array_merge(self::ATTRIBUTES['*'], self::ATTRIBUTES[$tag] ?? []);
        foreach (iterator_to_array($el->attributes) as $attr) {
            $name = strtolower($attr->nodeName);
            if (! in_array($name, $allowed, true)) {
                $el->removeAttributeNode($attr);

                continue;
            }
            $value = $attr->nodeValue;
            if (($name === 'href' && ! self::safeAddress($value, self::LINK_SCHEMES))
                || ($name === 'src' && ! self::safeAddress($value, self::IMAGE_SCHEMES))
                || ($name === 'target' && $value !== '_blank')
                || (in_array($name, ['width', 'height', 'colspan', 'rowspan'], true) && preg_match('/^\d{1,4}%?$/D', $value) !== 1)) {
                $el->removeAttributeNode($attr);
            }
        }

        if ($tag === 'a') {
            // a link that opens a new window never hands that window the page that opened it
            $el->removeAttribute('rel');
            if ($el->getAttribute('target') === '_blank') {
                $el->setAttribute('rel', 'noopener noreferrer nofollow');
            }
        }
    }

    /** @param list<string> $schemes */
    private static function safeAddress(string $address, array $schemes): bool
    {
        // the browser ignores tabs, line breaks, spaces and control characters inside the scheme: read the address the way it does
        $plain = preg_replace('/[\x00-\x20\x7f-\x9f\x{00a0}\x{200b}-\x{200f}\x{2028}\x{2029}\x{feff}]+/u', '', $address) ?? '';
        if ($plain === '') {
            return false;
        }
        if (preg_match('/^([a-z][a-z0-9+.\-]*):/i', $plain, $m) === 1) {
            return in_array(strtolower($m[1]), $schemes, true);
        }

        // no scheme: a relative address (a path, a query, an anchor, "//host") - but a colon before any slash would be a scheme the pattern above refused to name
        return ! preg_match('/^[^\/?#]*:/', $plain);
    }
}

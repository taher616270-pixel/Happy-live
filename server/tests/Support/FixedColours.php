<?php

declare(strict_types=1);

namespace Tests\Support;

/**
 * The one reader of "a colour typed into a file" (owner decision 2026-11-03: every colour of the panel is the palette, nothing is typed). It was three
 * readers with three lists (the panel's guard: the hex and the functions, and only in the base; a module's guard: its own names, its own functions), and a
 * colour written in a shape one list did not know ("color: Highlight", "lab()") passed the other two. This is the one list: a guard that wants to know what a
 * colour typed into a file is calls it. A guard of a feature should call it instead of keeping a list of names and functions of its own; until it does, it reads its own.
 *
 * What is a literal, in a *.blade.php, *.css, *.js or *.html file (a comment counts: a colour named in a comment is a colour to find):
 *   - a hex colour: #RGB, #RRGGBB, #RRGGBBAA, and #RGBA when it has a letter in it (#f008); the same encoded for a data URI (%23ff0000, %2523ff0000); four digits and
 *     nothing else (#0008, black at 53%) in the value of a colour property (a #1228 in a comment is an issue number); an HTML entity (&#039;) is not one;
 *   - a colour function: rgb( rgba( hsl( hsla( hwb( lab( lch( oklab( oklch( and color(srgb ...), color(display-p3 ...), color(from ...), color(--x ...);
 *   - a colour keyword (red, darkkhaki, white... the 148) or a system colour (Highlight, Canvas, ButtonFace, Window...: the browser and the OS paint them, not the
 *     palette) in the value of a colour property. A colour property is a custom property (--x), anything that ends in color or colour, background, border (its sides,
 *     its image), outline, fill, stroke, the shadows, text-stroke, text-decoration, text-emphasis, column-rule, caret, list-style, mask, shape-outside, box-reflect, filter,
 *     initial-value of @property, override-colors, fillStyle and strokeStyle; written the CSS way (box-shadow) or the script's (boxShadow), with or without a vendor prefix.
 *     Where that value is written:
 *       a stylesheet, a <style> block, a style="" attribute, el.style.cssText = 'color: red': any word of the value;
 *       a string of a script or a tag, whatever is in it: { color: 'red' }, el.style.border = '1px solid red', el.style.boxShadow = '0 0 4px red', el.style['background-color'] = `red`,
 *       css('border', '1px solid red'), setProperty('--x', 'red'), token('--success', 'green'), 'color' => 'red', fill="white", bgcolor="black", <body text="red" link="blue">;
 *       a tag attribute without quotes: <font color=red>, <rect fill=white />;
 *       the expression of a statement that names one of those properties, because the value is not always a string beside the property. A statement is a line and the lines
 *       the formatter broke it into (up to 8). After one of ? : ?? || && , [ => + return (the [ of an array, not of an index), a keyword alone ('red') or a CSS value with a keyword in
 *       it ('1px solid red', 'linear-gradient(red, blue)'; a text that has a digit in it is read as one) is a literal: el.style.color = ok ? 'green' : 'red',
 *       backgroundColor: ['red', 'green'], getComputedStyle(el).color || 'black', .attr('fill', d => d.on ? 'red' : 'blue'), style="color: {{ $c ?? 'red' }}";
 *   - the colour in the URL of an image service (placeholder.com/80/667eea, placehold.co/100x100/ff0000);
 *   - a fixed-colour utility class: bg-white, text-black, border-red-500, from-blue-600.
 * Not a literal: var(--token), color-mix(... var(--token) ...), transparent, currentColor, inherit, a keyword inside url(...), the name of a colour inside a longer word
 * (grayscale, red-500 as a class, --red), a keyword that is compared (tone === 'red'), the value of an attribute (data-tone="red"), the argument of a call (__('Gold'),
 * $palette->get('gold')) or the key of an index ($palette['gold']), a text that has no digit in it ('Red alert'), a call of a function that happens to be called rgb or color
 * (self::rgb(), d3.rgb(), color(i)).
 * Not read: PHP (a controller, an entity, an e-mail layout that print a colour); a keyword kept in a variable and given to the property by another statement (const tone =
 * ok ? 'green' : 'red'; el.style.color = tone;), or alone where no colour property is (const tone = 'red'), or as the argument of a call (el.style.color = pick('red'));
 * a property that is not in the list above (the list is closed: when one shows up, add it with a row); a statement of more than 8 lines; a CSS escape (\72 ed), a hex
 * built from strings, <meta name="theme-color" content="white">, an SVG file on its own.
 *
 * A guard of a feature calls it and keeps no list of its own:
 *     $this->assertSame([], FixedColours::scan(base_path(), 'Modules/Form', ['blade.php', 'css', 'js', 'html'], true));   // file => ["line kind literal"]
 *     $this->assertSame(0, FixedColours::count($renderedPage));                                                          // a page as it was answered
 */
final class FixedColours
{
    /** the 148 CSS colour keywords (transparent and currentColor are not colours of their own: they are not here) */
    public const NAMES = 'aliceblue antiquewhite aqua aquamarine azure beige bisque black blanchedalmond blue blueviolet brown burlywood cadetblue chartreuse chocolate coral cornflowerblue cornsilk crimson cyan darkblue darkcyan darkgoldenrod darkgray darkgreen darkgrey darkkhaki darkmagenta darkolivegreen darkorange darkorchid darkred darksalmon darkseagreen darkslateblue darkslategray darkslategrey darkturquoise darkviolet deeppink deepskyblue dimgray dimgrey dodgerblue firebrick floralwhite forestgreen fuchsia gainsboro ghostwhite gold goldenrod gray green greenyellow grey honeydew hotpink indianred indigo ivory khaki lavender lavenderblush lawngreen lemonchiffon lightblue lightcoral lightcyan lightgoldenrodyellow lightgray lightgreen lightgrey lightpink lightsalmon lightseagreen lightskyblue lightslategray lightslategrey lightsteelblue lightyellow lime limegreen linen magenta maroon mediumaquamarine mediumblue mediumorchid mediumpurple mediumseagreen mediumslateblue mediumspringgreen mediumturquoise mediumvioletred midnightblue mintcream mistyrose moccasin navajowhite navy oldlace olive olivedrab orange orangered orchid palegoldenrod palegreen paleturquoise palevioletred papayawhip peachpuff peru pink plum powderblue purple rebeccapurple red rosybrown royalblue saddlebrown salmon sandybrown seagreen seashell sienna silver skyblue slateblue slategray slategrey snow springgreen steelblue tan teal thistle tomato turquoise violet wheat white whitesmoke yellow yellowgreen';

    /** the CSS system colours (CSS Color 4, and the deprecated ones the browsers still paint): the OS or the browser chooses them, the palette does not */
    public const SYSTEM = 'Canvas CanvasText LinkText VisitedText ActiveText ButtonFace ButtonText ButtonBorder Field FieldText Highlight HighlightText SelectedItem SelectedItemText Mark MarkText GrayText AccentColor AccentColorText ActiveBorder ActiveCaption AppWorkspace Background ButtonHighlight ButtonShadow CaptionText InactiveBorder InactiveCaption InactiveCaptionText InfoBackground InfoText Menu MenuText Scrollbar ThreeDDarkShadow ThreeDFace ThreeDHighlight ThreeDLightShadow ThreeDShadow Window WindowFrame WindowText';

    /** the system colours that are also plain words: read as a colour where a value is written, never as a bare 'Menu' or "Window" beside a property */
    public const PLAIN = 'Canvas Field Mark Menu Scrollbar Window Background';

    /** third-party files shipped as they came inside a module (bootstrap's own stylesheet, the jVectorMap stylesheet, a player): not ours to repaint */
    public const VENDOR = ['/Resources/public/vendor/'];

    /**
     * the palette file of an event plugin, of an event module only (Modules/Event*; the same file in any other module is counted) (owner 2026-11-13, confirmed 11-15): each event is a plugin with its OWN look and its colours are typed in one file, Resources/public/events/<plugin>/tokens.css,
     * custom properties only (Events' EventPluginPaletteTest holds that); the page never reads the app or panel theme. That file IS the palette, so it is not counted as a colour typed into a module;
     * the plugin's look.css, its views and every other file of the module are counted as before.
     */
    public const PLUGIN_PALETTE = '#^Modules/Event[A-Za-z]*/Resources/public/events/[a-z0-9_]+/tokens\.css$#';

    /** the lines a statement may be broken into (a ternary, an array, an argument list the formatter split) before it is read as one */
    private const STATEMENT_LINES = 8;

    /** a CSS value is short: a longer string in an expression is a stylesheet or a text (a CSS-in-JS string, a message), and the declarations in it are read as declarations */
    private const VALUE_LENGTH = 300;

    /**
     * the properties whose value is, or holds, a colour: a custom property, anything that ends in "color" or "colour", the shorthands that take one, the canvas properties.
     * Written in CSS (box-shadow) or in a script (boxShadow, webkitTextStroke): the hyphen of a compound is optional, and the pattern is read without case. The same words
     * make a statement one about a colour property, where the quoted keywords of an expression are colours.
     */
    private const PROPERTIES = '(?:-?(?:webkit|moz|ms)-?|-o-)?(?:--[\w-]+|[\w-]*colou?r|initial-?value|override-?colors|background(?:-?image)?|border(?:-?[a-z]++)*+|outline|fill|stroke|(?:box|text)-?shadow|text-?(?:stroke|decoration|emphasis)|column-?rule|caret|list-?style(?:-?image)?|mask(?:-?image)?|shape-?outside|box-?reflect|(?:backdrop-?)?filter|fillStyle|strokeStyle)';

    /** a string that is a CSS value and not a text: it has a digit in it (1px, 0 0 4px, 40%), a call (linear-gradient(red, blue)) or a style word of a border, a line or a shadow */
    private const CSS_VALUE = '/\d|[\w-]\(|(?<![\w-])(?:solid|dashed|dotted|double|groove|ridge|inset|outset|underline|overline|wavy)(?![\w-])/i';

    /** 8, 6 or 3 digits, or 4 when one of them is a letter (#f008): #1228 is an issue number, and a 5 or 7 digit run is not a colour at all */
    private const HEX_DIGITS = '(?:[0-9a-f]{8}|[0-9a-f]{6}|[0-9a-f]{3}|(?=[0-9a-f]{0,3}[a-f])[0-9a-f]{4})';

    /** the colour functions; a call of a PHP or JS function of the same name (self::rgb(), $x->rgb(), d3.rgb(), $hsl()) is not one */
    private const FUNCTIONS = '(?<![\w$.-])(?<!::)(?<!->)(?:(?:rgba?|hsla?|hwb|lab|lch|oklab|oklch)\(|color\(\s*(?=srgb|display-p3|a98-rgb|prophoto-rgb|rec2020|xyz|from\b|--))';

    /** a fixed-colour utility class of Tailwind (and of Bootstrap's own text-white, bg-white) */
    private const UTILITY = '(?<![\w-])(?:bg|text|border|ring|fill|stroke|from|via|to|divide|outline|decoration|accent|caret|shadow|placeholder)-(?:white|black|(?:slate|gray|zinc|neutral|stone|red|orange|amber|yellow|lime|green|emerald|teal|cyan|sky|blue|indigo|violet|purple|fuchsia|pink|rose)-\d{2,3})(?![\w-])';

    /** the call of the stylesheet: a keyword inside url() is a path (img/red/icon.png), not a colour */
    private const URL = '/url\((?:"[^"\n]*"|\'[^\'\n]*\'|[^)\n]*)\)/i';

    /**
     * Every literal in a text, in the order of the file.
     *
     * @return list<array{0: int, 1: string, 2: string}> [byte offset of the literal, kind (hex, function, name, class, image), the literal as written]
     */
    public static function find(string $text): array
    {
        // an entity is not a colour (&#039; is #039 to a hex pattern); blanked in place, so every offset and line stays where it was
        $plain = self::blank($text, '/&#(?:\d+|x[0-9a-f]+);/i');
        $names = str_replace(' ', '|', self::NAMES);
        $colours = str_replace(' ', '|', self::NAMES . ' ' . self::SYSTEM);
        $bare = str_replace(' ', '|', self::NAMES . ' ' . implode(' ', array_diff(explode(' ', self::SYSTEM), explode(' ', self::PLAIN))));
        $hits = [];

        foreach ([
            ['hex', '/(?<lit>#' . self::HEX_DIGITS . ')\b/i'],
            ['hex', '/(?<lit>%(?:25)?23' . self::HEX_DIGITS . ')\b/i'],
            ['function', '/(?<lit>' . self::FUNCTIONS . ')/i'],
            ['class', '/(?<lit>' . self::UTILITY . ')/'],
            ['image', '~(?:placeholder\.com|placehold\.(?:co|it)|dummyimage\.com)/\d+(?:x\d+)?/(?<lit>[0-9a-fA-F]{3,8})(?![0-9a-zA-Z])~'],
            // the body's own colour attributes (text, link, vlink, alink: the 148 only, they are props of components too)
            ['name', '/\b(?:text|link|vlink|alink)\s*=\s*["\']\s*(?<lit>' . $names . ')\s*["\']/i'],
            // a colour attribute of a tag written without quotes: <font color=red>, <rect fill=white />, <table bgcolor=white>
            ['name', '/(?<![\w-])(?:[\w-]*color|fill|stroke)=(?<lit>' . $names . ')(?=[\s\/>])/i'],
        ] as [$kind, $pattern]) {
            foreach (self::matches($pattern, $plain) as $m) {
                $hits[$m['lit'][1]] ??= [$m['lit'][1], $kind, $m['lit'][0]];
            }
        }

        // the string a script or a tag gives to a colour property, whatever is in it: the attribute of a tag (fill="white", bgcolor="black"), the key of an object or of an array
        // ({ color: 'red' }, { border: '1px solid red' }, 'color' => 'red'), an assignment (el.style.fill = "white", el.style['background-color'] = `red`), and the call that
        // names the property and then the value (css('color', 'red'), setProperty('--x', 'red'), token('--success', 'green'))
        foreach ([
            '/(?<![\w-])' . self::PROPERTIES . '[\'"`]?\s*+\]?\s*(?:=>|[:=])\s*(?<q>[\'"`]|%22|%27)(?<v>(?:\\\\.|(?!\k<q>)[^\n\\\\])*+)\k<q>/i',
            '/[\'"`]' . self::PROPERTIES . '[\'"`]\s*,\s*(?<q>[\'"`])(?<v>(?:\\\\.|(?!\k<q>)[^\n\\\\])*+)\k<q>/i',
        ] as $pattern) {
            foreach (self::matches($pattern, $plain) as $m) {
                foreach (self::inValue($m['v'][0], $m['v'][1], $colours) as [$at, $kind, $literal]) {
                    $hits[$at] ??= [$at, $kind, $literal];
                }
            }
        }

        // the value of a colour property of a stylesheet, a <style> block or a style="" attribute: it ends at ; } or a quote. A keyword inside url() is a path
        // (img/red/icon.png), not a colour: the url() is blanked for this one (the hex of a data URI was read above)
        $css = self::blank($plain, self::URL);
        foreach (self::matches('/(?<![\w-])' . self::PROPERTIES . '\s*:\s*(?<value>[^;{}"\']*+)/i', $css) as $declaration) {
            foreach (self::inValue($declaration['value'][0], $declaration['value'][1], $colours) as [$at, $kind, $literal]) {
                $hits[$at] ??= [$at, $kind, $literal];
            }
        }

        // the strings of an expression in a statement that names a colour property, where the value is an expression and not the string beside the property (a ternary, a
        // fallback, an array, an argument): one that is a keyword on its own ('red'), and one that is a CSS value with a keyword in it ('1px solid red', '0 0 4px red'; a text
        // that has a digit in it is read like one). What is not after an operator is not read: a compared word (tone === 'red'), the value of an attribute (data-tone="red"),
        // the argument of a call (__('Gold'), $palette->get('gold')), the key of an index ($palette['gold'])
        $namesAProperty = '/(?<![\w-])' . self::PROPERTIES . '/i';
        foreach (self::statements($css) as [$start, $source]) {
            if (self::matches($namesAProperty, $source) === []) {
                continue;
            }
            foreach (self::matches('/(?:\?|:|,|(?<![\w$)\]])\[|\|\||&&|=>|\+|return)\s*(?<q>[\'"`])(?<v>(?:\\\\.|(?!\k<q>)[^\n\\\\])*+)\k<q>/', $source) as $m) {
                $base = $start + $m['v'][1];
                $alone = self::matches('/^\s*(?<lit>' . $bare . ')\s*$/i', $m['v'][0]);
                $found = $alone !== []
                    ? [[$base + $alone[0]['lit'][1], 'name', $alone[0]['lit'][0]]]
                    : (strlen($m['v'][0]) <= self::VALUE_LENGTH && self::matches(self::CSS_VALUE, $m['v'][0]) !== [] ? self::inValue($m['v'][0], $base, $colours) : []);
                foreach ($found as [$at, $kind, $literal]) {
                    $hits[$at] ??= [$at, $kind, $literal];
                }
            }
        }

        ksort($hits);

        return array_values($hits);
    }

    public static function count(string $text): int
    {
        return count(self::find($text));
    }

    public static function line(string $text, int $offset): int
    {
        return substr_count($text, "\n", 0, $offset) + 1;
    }

    /**
     * The literals of the files of a folder (Modules, resources/views, public/css): relative path (/ separators) => ["line kind literal", ...].
     * A file that holds none is not in the answer.
     *
     * @param  list<string>  $extensions  without the dot: ['blade.php', 'css', 'js']
     * @param  string  $root  the project root
     * @return array<string, list<string>>
     */
    public static function scan(string $root, string $dir, array $extensions, bool $skipTests = false): array
    {
        $found = [];
        $root = rtrim(str_replace('\\', '/', $root), '/');
        if (! is_dir($root . '/' . $dir)) {
            return $found;
        }
        $suffixes = implode('|', array_map(static fn (string $e): string => preg_quote($e, '/'), $extensions));
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/' . $dir, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            $path = str_replace('\\', '/', $file->getPathname());
            if (! preg_match('/\.(?:' . $suffixes . ')$/', $path) || preg_match('/\.min\.(?:css|js)$/', $path) || str_contains($path, '/node_modules/')) {
                continue;
            }
            $rel = substr($path, strlen($root) + 1);
            if ($skipTests && str_contains($rel, '/Tests/')) {
                continue;
            }
            foreach (self::VENDOR as $vendor) {
                if (str_contains($rel, $vendor)) {
                    continue 2;
                }
            }
            if (preg_match(self::PLUGIN_PALETTE, $rel) === 1) {
                continue;
            }
            $text = (string) file_get_contents($path);
            foreach (self::find($text) as [$offset, $kind, $literal]) {
                $found[$rel][] = self::line($text, $offset) . ' ' . $kind . ' ' . self::shorten($literal);
            }
        }
        ksort($found);

        return $found;
    }

    /**
     * Every match of a pattern, each group as [text, byte offset]. The one place a pattern runs: a match the regex engine gives up on (backtrack limit, JIT
     * stack) stops the test, because a guard that goes quiet when the engine gives up is a guard that passes.
     *
     * @return list<array<string|int, array{0: string, 1: int}>>
     */
    public static function matches(string $pattern, string $subject): array
    {
        if (preg_match_all($pattern, $subject, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE) === false) {
            throw new \RuntimeException('FixedColours: ' . preg_last_error_msg() . ' (' . $pattern . ')');
        }

        return $m;
    }

    /**
     * What is a colour in the value of a colour property: a keyword or a system colour as a word of it, and four digits after a # (#0008). Offsets are those of the text
     * the value was cut from (the base is where the value starts in it).
     *
     * @return list<array{0: int, 1: string, 2: string}>
     */
    private static function inValue(string $value, int $base, string $colours): array
    {
        $value = self::blank($value, self::URL);
        $found = [];
        foreach (self::matches('/(?<![\w-])(?<lit>' . $colours . ')(?![\w-])/i', $value) as $m) {
            $found[] = [$base + $m['lit'][1], 'name', $m['lit'][0]];
        }
        foreach (self::matches('/(?<lit>#[0-9]{4})(?![\w-])/', $value) as $m) {
            $found[] = [$base + $m['lit'][1], 'hex', $m['lit'][0]];
        }

        return $found;
    }

    /**
     * The text as the statements an expression is read in: a line goes on with the next one while its expression does (an open ( or [, an operator at its end, an
     * operator at the start of the next line), up to STATEMENT_LINES lines, so a ternary, an array or the arguments of a call the formatter broke are one statement,
     * whichever of their lines names the property. Every other line is a statement of its own.
     *
     * @return list<array{0: int, 1: string}> [byte offset of the statement, its text]
     */
    private static function statements(string $text): array
    {
        $statements = [];
        $start = 0;
        $at = 0;
        $current = '';
        $lines = 0;
        $physical = preg_split('/(?<=\n)/', $text, -1, PREG_SPLIT_NO_EMPTY);
        if ($physical === false) {
            throw new \RuntimeException('FixedColours: ' . preg_last_error_msg() . ' (the lines of a text)');
        }
        foreach ($physical as $line) {
            if ($current !== '' && ($lines >= self::STATEMENT_LINES || ! self::goesOn($current, $line))) {
                $statements[] = [$start, $current];
                [$start, $current, $lines] = [$at, '', 0];
            }
            $current .= $line;
            $lines++;
            $at += strlen($line);
        }
        if ($current !== '') {
            $statements[] = [$start, $current];
        }

        return $statements;
    }

    /**
     * does the statement that is read so far go on in the next line: a bracket is open (one inside a string is not), the line ends with an operator (as it is written:
     * `ok ? 'a' : 'b'` ends with a string, not with the :), or the next line starts with one
     */
    private static function goesOn(string $statement, string $next): bool
    {
        $code = self::blank($statement, '/([\'"`])(?:\\\\.|(?!\1).)*+\1/');

        return substr_count($code, '(') + substr_count($code, '[') > substr_count($code, ')') + substr_count($code, ']')
            || self::matches('/(?:\|\||&&|=>|[?:=+])\s*$/', $statement) !== []
            || self::matches('/^\s*(?:\?|:\s|\|\||&&|\+\s)/', $next) !== [];
    }

    private static function shorten(string $literal): string
    {
        $literal = (string) preg_replace('/\s+/', ' ', $literal);

        return strlen($literal) > 40 ? substr($literal, 0, 40) . '...' : $literal;
    }

    /** the text with every match of the pattern turned into spaces (newlines kept): the same length, so the offsets and the lines of what is left do not move */
    private static function blank(string $text, string $pattern): string
    {
        foreach (self::matches($pattern, $text) as $m) {
            $text = substr_replace($text, (string) preg_replace('/[^\n]/', ' ', $m[0][0]), $m[0][1], strlen($m[0][0]));
        }

        return $text;
    }
}

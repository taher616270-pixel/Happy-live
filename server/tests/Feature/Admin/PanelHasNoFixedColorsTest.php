<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\FixedColours;

/**
 * Owner decision 2026-11-03: no colour is typed into the panel's stylesheet or pages; every one is the app's palette (the six colours of Settings > App colors,
 * App\Support\PanelPalette through App\Support\PanelTheme). The same idea as the app's test/architecture/fixed_colors_by_folder_test.dart.
 *
 * One reader decides what a colour typed into a file is: Tests\Support\FixedColours (its header lists every shape: hex, the colour functions rgb( hsl( hwb( lab( lch(
 * oklab( oklch( color(), the 148 keywords, the system colours such as Highlight and Canvas, a fixed-colour utility class). This test applies it to every file of the
 * panel, and to every module the same way:
 *   - resources/views and public/css and public/js must have none;
 *   - a module still has the number below (a *.blade.php, *.css, *.js or *.html file, not Tests; every kind of literal, the same function as the views). The table only
 *     goes down: when a module is cleaned, lower its number, and the test says so. A module that is not in the table has none. Third-party files that ship inside a
 *     module (a vendor/ folder) are not ours to repaint and are left out by name: see FixedColours::VENDOR.
 * A guard of a feature should call FixedColours::scan() or ::count() instead of keeping a list of names and functions of its own, so that a shape one list forgot cannot pass
 * the others; until it does, it reads its own list as well as this test does. PHP is not read: a colour typed in a .php file (a controller, an entity, an e-mail layout) is
 * seen by no guard here; the header of FixedColours lists what else it leaves.
 */
class PanelHasNoFixedColorsTest extends TestCase
{
    /** the files of a module that can paint */
    private const MODULE_FILES = ['blade.php', 'css', 'js', 'html'];

    /**
     * module => number of colour literals still in its views, stylesheets and scripts (not Tests), of every kind. Lower it when you clean one; never raise it.
     * Counted with the one function the views are: a row here is a feature that is closed (nobody cleans it now), or a gateway whose owner takes it to zero.
     */
    private const MODULES = [
        'AdminPositions' => 140,
        'EventPk' => 97,
        'Gifts' => 1,
        'VoiceRooms' => 3,
    ];

    /** a read of the removed config/looks.php: config('looks.x'), config("looks.x"), config('looks') */
    private const LOOKS_READ = '/config\(\s*[\'"]looks[.\'"]/';

    private static function root(): string
    {
        return dirname(__DIR__, 3);
    }

    /** @return array<string, array<string, list<string>>> module => file (relative, / separators) => ["line kind literal", ...] */
    private static function modules(string $root): array
    {
        $perModule = [];
        foreach (FixedColours::scan($root, 'Modules', self::MODULE_FILES, true) as $file => $hits) {
            $perModule[explode('/', $file)[1]][$file] = $hits;
        }
        ksort($perModule);

        return $perModule;
    }

    /** @return list<string> "file line kind literal" */
    private static function flat(array $files): array
    {
        $lines = [];
        foreach ($files as $file => $hits) {
            foreach ($hits as $hit) {
                $lines[] = $file . ':' . $hit;
            }
        }

        return $lines;
    }

    public function test_the_panels_own_views_stylesheets_and_scripts_have_no_colour_literal(): void
    {
        $root = self::root();
        $views = self::flat(FixedColours::scan($root, 'resources/views', ['blade.php']));
        $css = self::flat(FixedColours::scan($root, 'public/css', ['css']));
        $js = self::flat(FixedColours::scan($root, 'public/js', ['js']));

        $this->assertSame([], $views, 'resources/views: use var(--token) (css) or PanelTheme (an e-mail)');
        $this->assertSame([], $css, 'public/css: use var(--token)');
        $this->assertSame([], $js, 'public/js: read the token (getComputedStyle) or set a class, never type the colour');
    }

    /**
     * config/looks.php is gone (the panel takes the six colours): a read of it answers null, so the colour typed beside it
     * (`config('looks.secondaryColor') ?: '#1A1A1A'`) is the one that reached the screen, whatever the admin chose. No view, class or module reads it.
     */
    public function test_nothing_reads_a_colour_from_the_removed_looks_config(): void
    {
        $base = self::root();
        $reads = [];
        foreach (['resources/views', 'app', 'Modules'] as $dir) {
            if (! is_dir($base . '/' . $dir)) {
                continue;
            }
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($base . '/' . $dir, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                $path = str_replace('\\', '/', $file->getPathname());
                if (! preg_match('/\.php$/', $path) || str_contains($path, '/Tests/') || str_contains($path, '/vendor/') || str_contains($path, '/node_modules/')) {
                    continue;
                }
                if (preg_match(self::LOOKS_READ, (string) file_get_contents($path))) {
                    $reads[] = substr($path, strlen($base) + 1);
                }
            }
        }

        $this->assertSame([], $reads, 'take the colour from App\Support\PanelTheme (a token) or PanelColors::resolved() (a document that cannot read a token)');
        $this->assertSame(1, preg_match(self::LOOKS_READ, "--secondary-color: {{ config('looks.secondaryColor') ?: 'a fixed fallback' }};"), 'the scan sees the read');
        $this->assertSame(0, preg_match(self::LOOKS_READ, "config('looksome.x') and config('app.looks')"), 'and only that read');
    }

    #[\PHPUnit\Framework\Attributes\Group('monorepo')]
    public function test_each_module_has_no_more_colour_literals_than_its_number_and_the_numbers_only_go_down(): void
    {
        $raised = [];
        $lower = [];
        $perModule = self::modules(self::root());
        foreach ($perModule as $module => $files) {
            $n = count(self::flat($files));
            $ceiling = self::MODULES[$module] ?? 0;
            if ($n > $ceiling) {
                $raised[] = "$module has $n (table: $ceiling), the first of them:\n    " . implode("\n    ", array_slice(self::flat($files), 0, 12));
            } elseif ($n < $ceiling) {
                $lower[] = "$module has $n: lower its number from $ceiling";
            }
        }
        foreach (self::MODULES as $module => $ceiling) {
            if (! isset($perModule[$module])) {
                $lower[] = "$module has 0: remove it from the table";
            }
        }

        // one assertion, so a run that fails for a module that is over its number still says which numbers are too high
        $this->assertSame([], array_merge($raised, $lower), 'a module that has more than its number has a colour typed into it (any shape: hex, rgb()/hsl()/lab()/oklch()/color(), a keyword, a system colour): use var(--token) or the palette; one that has fewer was cleaned: the table only goes down, write the new number');
    }

    /**
     * The shapes the three older guards did not share: the module guard counted the hex only (a module's rgba(), its keywords, its scripts were never counted), a
     * module's own guard knew its own list of functions, and the system colours (color: Highlight) and lab()/color() were in none of them.
     *
     * @return array<string, array{0: string, 1: int}>
     */
    public static function literalsProvider(): array
    {
        return [
            'short hex' => ['a{color:#fff}', 1],
            'long hex and hex with alpha' => ['a{color:#A1B2C3;background:#A1B2C3CC}', 2],
            'a four digit hex with a letter in it' => ['a{color:#f008}', 1],
            'hex of a data uri' => ["a{background:url(\"data:image/svg+xml,%3Csvg%3E%3Crect fill='%23ff0000'/%3E%3C/svg%3E\")}", 1],
            'rgb, rgba' => ['a{color:rgb(1,2,3);box-shadow:0 0 1px rgba(0,0,0,.5)}', 2],
            'hsl, hsla, oklch' => ['a{color:hsl(1 2% 3%);background:hsla(1,2%,3%,.5);fill:oklch(.5 .1 20)}', 3],
            'hwb, lab, lch, oklab' => ['a{color:hwb(194 0% 0%);background:lab(50% 40 59);fill:lch(52% 72 56);stroke:oklab(40% .1 .04)}', 4],
            'oklch in an inline style' => ['<div style="color: oklch(0.6 0.2 30)">x</div>', 1],
            'lab in a border' => ['footer a { border-color: lab(50% 40 59); }', 1],
            'color() of a colour space' => ['a{color:color(srgb 1 0 0);background:color(display-p3 .9 .1 .1);border-color:color(from var(--x) srgb r g b)}', 3],
            'a name as a value' => ['a{background: darkkhaki; border: 1px solid red}', 2],
            'a name inside a shadow' => ["a{box-shadow:0 1px 2px\n  gray}", 1],
            'a name after a url' => ["a{background: url('x.png') no-repeat red}", 1],
            'a name as the fallback of a var' => ['a{color: var(--x, red)}', 1],
            'a name in a custom property' => [':root{--accent: salmon}', 1],
            'a name in a vendor property' => ['a{-webkit-text-fill-color: tomato;-webkit-tap-highlight-color: red}', 2],
            'a name in a vendor shadow' => ['a{-moz-box-shadow: 0 0 3px black;-webkit-box-shadow: 0 0 3px white}', 2],
            'a name in a text emphasis and a column rule' => ['a{text-emphasis: filled red;column-rule: 1px solid blue}', 2],
            'a name in a mask and a backdrop filter' => ['a{mask-image: linear-gradient(black, transparent);backdrop-filter: drop-shadow(0 0 2px red)}', 2],
            'a name in an outline, a text decoration and a text shadow' => ['a{outline: 2px solid red;text-decoration: underline wavy blue;text-shadow: 0 0 2px green}', 3],
            'a name in a background image' => ['a{background-image: linear-gradient(red, var(--x))}', 1],
            'a name in a side of a border' => ['a{border-top-color: red;border-inline-start: 2px solid blue}', 2],
            'a name in a fill and a stroke' => ['svg{fill: gold;stroke: silver}', 2],
            'a name in a caret and an accent colour' => ['a{caret-color: red;accent-color: blue}', 2],
            'a name in an svg attribute' => ['<rect fill="white" stroke=\'black\'>', 2],
            'a name in the colour attributes of a body and of a gradient stop' => ['<body text="red" link="blue" vlink="green" alink="gold"><stop stop-color="navy"><feFlood flood-color="teal">', 6],
            'properties, names and functions in capitals' => ['a{COLOR: RED; Background: BLUE; border-color: RGBA(1,2,3,.5)}', 3],
            'a name in capitals in a script' => ["el.style.color = 'WHITE'; el.style.fill = \"Red\"", 2],
            'a name in a comment declaration' => ['/* `select > option { color: black }` */', 1],
            'a name in an inline style with single quotes' => ["<div style='color: red'>x</div>", 1],
            'the system colour of the review' => ['<span style="color: Highlight">x</span>', 1],
            'system colours in any case and place' => ['a{color:HIGHLIGHTTEXT;background:Canvas;border:1px solid ButtonFace;box-shadow:0 0 2px CanvasText;scrollbar-color:Highlight Window}', 6],
            'a system colour in an attribute' => ['<rect fill="Window" stroke="WindowText"><font color="Highlight">x</font>', 3],
            'a name in a script object' => ["new Chart(c, { borderColor: 'red', color: \"white\" })", 2],
            'a name in a json key' => ['{"color": "red"}', 1],
            'a name given to the canvas' => ["ctx.fillStyle = 'red'; ctx.strokeStyle = 'blue'; el.style.fill = \"white\"", 3],
            'a name in a call of the script' => ["\$('.x').css('color', 'red'); el.setAttribute('fill', 'blue'); el.style.setProperty('--tone', 'green')", 3],
            'the fallback colour of a token read' => ["token('--success', 'green')", 1],
            'a system colour in a script' => ["el.style.color = 'Highlight'", 1],
            'a name in a style written by a script' => ["el.style.cssText = 'color: red; padding: 0'", 1],
            'a fixed-colour utility class' => ['<div class="p-2 bg-white text-gray-500 from-blue-600">', 3],
            'a colour in the path of an image service' => ['<img src="https://via.placeholder.com/80/667eea/ffffff?text=BD">', 1],
            'a fallback typed beside a read' => ["{{ config('looks.x') ?: '#1A1A1A' }}", 1],

            // the review of the unified function (2026-11-04): a keyword in the expression of a colour property (the line `text.style.color = toggle.checked ? 'green' : 'red'` was in
            // four views until 10-26), a CSS value in a string, the spellings a script has for a property, the two properties the list did not have, and four digits
            'a ternary of names on a colour property' => ["text.style.color = toggle.checked ? 'green' : 'red';", 2],
            'a ternary of names in an object of a script' => ["{ color: ok ? 'green' : 'red' }", 2],
            'an array of names in a colour key' => ["backgroundColor: ['red', 'green']", 2],
            'a name after a fallback on the read of a colour' => ["var c = getComputedStyle(el).color || 'black';", 1],
            'names after an arrow function of an attr call' => [".attr('fill', d => d.on ? 'red' : 'blue')", 2],
            'a ternary of names in a blade style attribute' => ['<b style="color: {{ $stop ? \'green\' : \'red\' }}">', 2],
            'a fallback name in a blade style attribute' => ['style="color: {{ $c ?? \'red\' }}"', 1],
            'a border shorthand in a string of a script' => ["el.style.border = '1px solid red'", 1],
            'a border shorthand in an object of a script' => ["\$(x).css({ border: '1px solid red' })", 1],
            'a shadow shorthand on a camel case property' => ["el.style.boxShadow = '0 0 4px red'", 1],
            'a kebab case property written in brackets' => ["el.style['background-color'] = 'red'", 1],
            'a name in a template string' => ['el.style.color = `red`', 1],
            'text stroke with and without the vendor prefix' => ['a{-webkit-text-stroke: 1px red;text-stroke: 2px blue}', 2],
            'the initial value of a registered property' => ['@property --brand { syntax: "<color>"; inherits: false; initial-value: red; }', 1],
            'four digits are a colour where a value is written' => ['body{font-family:var(--font-face);background:#0008}', 1],
            'four digits in a string of a script and in an attribute' => ["el.style.background = '#0008'; <rect fill=\"#0008\"/>", 2],
            'four digits in a shadow' => ['a{box-shadow:0 0 0 1px #1234}', 1],

            // the spellings of a property and the properties that are written seldom: every alternative of the list needs a row of its own count
            'a name given to a variable that is called colour' => ["const colour = 'red';", 1],
            'the initial value written in a script' => ["CSS.registerProperty({ name: '--x', syntax: '<color>', inherits: false, initialValue: 'red' }); registered.initialValue = 'blue';", 2],
            'camel case properties of a script' => ["el.style.maskImage = 'linear-gradient(black, transparent)'; el.style.backdropFilter = 'drop-shadow(0 0 2px red)'; el.style.columnRule = '1px solid blue'; el.style.textDecoration = 'underline red'; el.style.textShadow = '0 0 4px black'; el.style.borderTop = '1px solid green'; el.style.backgroundImage = 'linear-gradient(white, gray)'", 8],
            'the prefix of a property written in a script and the old prefixes of a stylesheet' => ["el.style.webkitTextStroke = '1px red'; a{-ms-filter: drop-shadow(0 0 2px red);-o-box-shadow: 0 0 3px red}", 3],
            'a filter without the prefix' => ['a{filter: drop-shadow(0 0 2px red)}', 1],
            'the properties that take a colour and are seldom written' => ["a{caret: red;list-style-image: linear-gradient(red, blue);-webkit-box-reflect: below 0 linear-gradient(transparent, white);shape-outside: linear-gradient(black, transparent)} @font-palette-values --x { override-colors: 0 red } rule.overrideColors = '0 red'", 7],

            // the forms of a script and of a tag
            'a name in a php array of a view' => ["@include('x', ['color' => 'red'])", 1],
            'a value of two words in a php array' => ["@include('x', ['caret' => 'red block'])", 1],
            'a pair of a call that holds a value of several words' => ["\$(x).css('border', '1px solid red')", 1],
            'a system colour in a string of a script' => ["el.style.outline = '2px solid Highlight'", 1],
            'a property in brackets with spaces, and in backticks' => ["el.style[ 'color' ] = 'red'; el.style[`border-color`] = `blue`", 2],
            'colour attributes of a tag written without quotes' => ['<font color=red>x</font><table bgcolor=white><rect fill=white />', 3],
            'a name between the encoded quotes of a data uri' => ['a{background:url("data:image/svg+xml,%3Csvg xmlns=%22http://www.w3.org/2000/svg%22%3E%3Cpath fill=%22white%22 d=%22M0 0%22/%3E%3Cpath stroke=%27black%27/%3E%3C/svg%3E")}', 2],
            'a hex that was encoded twice' => ["background:url('data:x,%2523ff0000')", 1],
            'a colour in the path of the other image services' => ['<img src="//placehold.co/100x100/ff0000/ffffff"><img src="https://dummyimage.com/600x400/000/fff"><img src="https://placehold.it/80x80/abc">', 3],

            // a statement the formatter broke over lines is one statement, whichever line holds the property
            'a ternary of names on several lines' => ["el.style.color = ok\n    ? 'green'\n    : 'red';", 2],
            'a ternary of names that ends its lines with the operator' => ["el.style.color = ok ?\n    'green' :\n    'red';", 2],
            'an array of names on several lines' => ["backgroundColor: [\n    'red',\n    'green',\n],", 2],
            'a fallback on the next line' => ["var c = getComputedStyle(el).color\n    || 'black';", 1],
            'a ternary with no semicolon: the next statement is its own' => ["el.style.color = ok ? 'green' : 'red'\nconst tones = ['red', 'green']", 2],
            'the arguments of a call on several lines' => ["el.style.setProperty(\n    '--tone',\n    ok ? 'green' : 'red'\n);", 2],
            'a pair of a call written with backticks' => ['el.style.setProperty(`caret`, `red block`)', 1],

            // what an expression holds after each of its operators, and the CSS values a ternary holds
            'a name after and, a comma, an arrow and a plus' => ["el.style.color = ok && 'red'; fn({ fill: pick(ok, 'blue') }); .attr('stroke', d => 'gold'); el.style.border = w + 'px solid ' + 'green';", 4],
            'a CSS value in a ternary: a border, a shadow, a line, a gradient' => ["el.style.border = ok ? '1px solid green' : '1px solid red'; el.style.boxShadow = ok ? '0 0 4px red' : 'none'; el.style.textDecoration = ok ? 'underline red' : 'none'; el.style.background = ok ? 'linear-gradient(red, blue)' : 'none'", 6],
            'a system colour in an expression' => ["el.style.color = ok ? 'Highlight' : 'GrayText';", 2],
            'a name returned by a function that is about a colour' => ["function colorFor(tone) { return 'red'; }", 1],
            'a name in a ternary of a backtick or a double quote' => ['el.style.color = ok ? `green` : "red";', 2],
            'a name in an expression on each property that is read as one' => ["el.style.background = ok ? 'white' : 'black';\nel.style.outline = ok ? '2px solid red' : 'none';\nel.style.boxShadow = ok ? '0 0 4px red' : 'none';\nel.style.webkitTextStroke = ok ? '1px red' : 'none';\ninitialValue: ok ? 'gold' : 'blue',\nbgColour = ok ? 'tan' : 'teal';\nel.style.setProperty('--tone', ok ? 'green' : 'red');\ngetComputedStyle(el).getPropertyValue('--x') || 'pink';", 12],
        ];
    }

    #[DataProvider('literalsProvider')]
    public function test_the_scan_sees_each_kind_of_literal(string $text, int $count): void
    {
        $this->assertSame($count, FixedColours::count($text), $text);
    }

    public function test_the_scan_leaves_what_is_not_a_colour(): void
    {
        foreach ([
            '#user-add-form .x{color:var(--text-primary)}',
            'a{filter:grayscale(1);background:url(img/gold-star.png) no-repeat;border:1px solid var(--border)}',
            'a{color:transparent;background:currentColor;text-decoration:none;color:inherit}',
            'a{box-shadow:0 1px 2px color-mix(in srgb,var(--shadow-ink) 8%,transparent)}',
            'a{background:color-mix(in oklab, var(--a) 40%, var(--b))}',
            "{{ \$m['text'] }}",
            '.white-space{white-space:nowrap}',
            'a{color:var(--red);background:var(--c-pink)}',
            '<span class="badge-gold badge-silver text-red-warning">',
            'It&#039;s &#8211; fine &#x1F600; &#123;',
            '{{-- GX1 #1228 --}} <a href="#12345"></a>',
            "a{background-image:url('/img/red/icon.png')}",
            '{{ \App\Support\PanelPalette::rgb($x) }} <script>var c = d3.rgb(1,2,3); fn.hsl(1,2,3); $x->rgb(1,2,3); $hsl(1,2,3)</script>',
            '<p>Color.argb(1,2,3) and slab(4) and the_hsl(5) and a{x: my-rgb(1,2,3)}</p>',
            'fill.style.setProperty("--c", color(i))',
            'a{color: var(--tone-redwood); background: tangent; border: 1px solid darkgrayish}',
            '@media (prefers-color-scheme: dark) { a { color-scheme: light dark; accent-color: auto } }',
            '<label>Color (optional)</label><span>Highlight the row</span><b>Menu</b>',
            '<x-panel.badge text="Menu" link="Window" />',
            '<p>The red button and the white one</p>',
            "<div style='color: var(--x)'>the red lion</div> el.style.cssText = 'color: var(--y)'; var a = 'blue sky';",
            'a{font-family: "Open Sans", Tahoma, sans-serif}',
            "{{ __('red') }} {{ __('Highlight') }}",
            '<div style="color: {{ $c }}; background: {{ $bg ?? "var(--x)" }}">',
            '<a href="#top"></a><a href="#tab-red"></a>',
            "new InfoBox(__('Total Loss'), 'times-circle', 'red', null, 1)",

            // the review of the unified function: the lines the reader looks at and is told to leave
            "\$related.find('a').toggleClass('text-green text-muted');",
            "radioClass:'iradio_minimal-blue',",
            'shown(on === dark ? ink : (on ? white : Math.max(white, ink)))',
            "{{ \$tone === 'red' ? 'danger' : 'ok' }}",
            '/* see #1228 */',

            // a keyword beside a property that is not a colour: the attribute of a tag, a compared word, an index, the argument of a call, a text
            '<td class="border" data-tone="red">x</td> <option value="red" style="color: var(--x)">Red</option>',
            "<b style=\"color: {{ \$tone === 'red' ? 'var(--a)' : 'var(--b)' }}\">x</b> [data-tone='red'] { border-color: var(--x) }",
            "--gold: {{ \$palette['gold'] }}; color: {{ \$p->all()['gold'] }} {{ colors['red'] }}",
            "color: {{ \$palette->get('gold') }} {{ PanelTheme::tone('red') }} <td style=\"color: var(--x)\">{{ __('Gold') }} @lang('Silver')</td>",
            "<span style=\"color: var(--x)\">{{ \$ok ? 'Red alert' : 'All good' }}</span> <p style=\"border: 1px solid var(--border)\">the red button</p>",
            "el.style.color = x ? 'Menu' : 'Window'; el.style.color = ok ? 'var(--success-text)' : 'var(--danger-text)';",
            "el.style.border = '1px solid ' + c; el.style.border = 'none'; el.style.color = 'inherit'; el.style.fill = 'currentColor';",
            "el.style.background = 'url(img/red/x.png) no-repeat'; el.style.background = ok ? 'url(img/gold/x.png)' : 'none';",
            "const TONES = { ok: 'green', bad: 'red' }; const tone = 'red'; \$items->reject(fn (\$x) => \$x->tone === 'red')",
            "a{background: url(x.png?a,'red') no-repeat}",
            // a CSS value is short: a stylesheet kept in a string of a script is read as declarations, not as a value (its selectors and property names are words)
            'x.background = f(1, "' . str_repeat('.menu .window .field .mark { margin: 0 1px } ', 10) . '")',
            "function pick(tone) { return 'red'; }",
            '<a href="/x?color=red&size=1">x</a> <a href=/x?color=red&size=1>x</a>',
            "form.prefill = 'red'; item.unstroke = 'blue'; <x-field prefill=red unstroke=blue> form.prefill = ok ? 'red' : 'blue'",
            'a{color:#12345;background:#1234567}',
            // a statement is read on only while its expression goes on: the next one, a bracket inside a string, and a statement that never closes
            "el.style.color = x;\nconst tones = ['red', 'green'];",
            "el.style.color = x + '(';\nconst tones = ['red', 'green'];",
            "el.style.color = foo(\n    a,\n    b,\n    c,\n    d,\n    e,\n    f,\n    g,\n    h,\n    i,\n    ['red']",
        ] as $text) {
            $this->assertSame(0, FixedColours::count($text), $text);
        }
    }

    /**
     * A minified script is one line of hundreds of kilobytes, and a quote that never closes on it is the case that gave the regex engine up (JIT stack limit) in the reader of
     * the statements: the test stops with an error then, so a guard that went quiet would be a guard that passes.
     */
    public function test_a_very_long_line_with_a_quote_that_never_closes_does_not_stop_the_reader(): void
    {
        $this->assertSame(0, FixedColours::count("el.style.fn = go('" . str_repeat('x', 300000) . "\nconst tones = ['red'];"));
        $this->assertSame(0, FixedColours::count(str_repeat("a='b';c(\"d\");e=`f`;", 15000)));
        $this->assertSame(1, FixedColours::count(str_repeat('x', 300000) . "\nel.style.color = '#fff';"), 'and a line after it is read');
    }

    public function test_the_scan_reads_a_module_with_the_function_it_reads_the_views_with(): void
    {
        $root = sys_get_temp_dir() . '/fixed-colours-' . bin2hex(random_bytes(6));
        $made = [];
        $write = static function (string $relative, string $text) use ($root, &$made): void {
            $path = $root . '/' . $relative;
            if (! is_dir(dirname($path))) {
                mkdir(dirname($path), 0777, true);
            }
            file_put_contents($path, $text);
            $made[] = $path;
        };

        try {
            // the three shapes of the review, one per module, each in the kind of file the real module has it in
            $write('Modules/Alpha/Resources/views/feature_blocked.blade.php', '<div style="color: oklch(0.6 0.2 30)">403</div>');
            $write('Modules/Beta/Resources/views/unit_target_system_switch.blade.php', '<label style="color: Highlight">on</label>');
            $write('Modules/Gamma/Resources/views/webview/landing.blade.php', "<style>\nfooter a { border-color: lab(50% 40 59); }\n</style>");
            // a script and a stylesheet are read too, and a colour that is a hex or a keyword is not only a hex
            $write('Modules/Delta/Resources/public/js/chart.js', "const c = { backgroundColor: 'white' };");
            $write('Modules/Delta/Resources/public/css/delta.css', 'a{color:rgba(0,0,0,.5);border:1px solid red}');
            $write('Modules/Delta/Resources/views/page.html', '<p style="color: red">a static page</p>');
            // what is left alone: a test, a third-party folder, a minified file, an image, a module with no colour
            $write('Modules/Epsilon/Tests/views/colour.blade.php', '<p style="color: #fff; background: red">a test fixture</p>');
            $write('Modules/Epsilon/Resources/views/ok.blade.php', '<div style="color: var(--text-primary)">ok</div>');
            $write('Modules/Epsilon/Resources/public/vendor/lib/lib.css', 'a{color:#fff;background:red}');
            $write('Modules/Epsilon/Resources/public/js/lib.min.js', "x.color='#fff';");
            $write('Modules/Epsilon/Resources/public/img/icon.svg', '<svg><rect fill="#fff"/></svg>');

            $found = array_map(static fn (array $files): int => count(self::flat($files)), self::modules($root));
            $where = FixedColours::scan($root, 'Modules', self::MODULE_FILES, true)['Modules/Gamma/Resources/views/webview/landing.blade.php'] ?? [];
        } finally {
            // only what this test wrote, and only the folders between those files and its own temp root
            foreach ($made as $path) {
                @unlink($path);
            }
            $dirs = [];
            foreach ($made as $path) {
                for ($dir = dirname($path); strlen($dir) > strlen($root); $dir = dirname($dir)) {
                    $dirs[$dir] = true;
                }
            }
            uksort($dirs, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));
            foreach (array_keys($dirs) as $dir) {
                @rmdir($dir);
            }
            @rmdir($root);
        }

        $this->assertSame(['Alpha' => 1, 'Beta' => 1, 'Delta' => 4, 'Gamma' => 1], $found);
        $this->assertSame(['2 function lab('], $where, 'the owner of a module is told the line, the kind and the literal');
    }

    public function test_a_match_the_regex_engine_gives_up_on_stops_the_test_instead_of_reading_as_no_colour(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Backtrack limit exhausted');

        FixedColours::matches('/(?:\D+|<\d+>)*[!?]/', 'foobar foobar foobar');
    }
}

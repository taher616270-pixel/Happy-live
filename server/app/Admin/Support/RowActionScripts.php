<?php

namespace App\Admin\Support;

/**
 * Laravel-admin gives every row action instance its own selector
 * (`.grid-row-action-<uniqid>`, Action::selector() keys on spl_object_id) and
 * every instance registers a full copy of the same handler through
 * Admin::script(). 20 users x 4 row actions = 80 copies, ~180 KB of inline
 * script in the page and again in every pjax fragment.
 *
 * Scripts that differ only in that selector are one handler bound to many
 * elements. This folds them into the first copy, whose selector becomes the
 * list of all of them, so every element is still bound by the same code.
 * Anything else (other prefixes, a body that mentions its own selector twice,
 * bodies that really differ) is left exactly as it was.
 */
final class RowActionScripts
{
    private const FIRST_SELECTOR = '~\$\(\'(\.grid-row-action-[A-Za-z0-9]+)\'\)\.off\(~';

    /**
     * @param  iterable<mixed>  $scripts  Admin::$script as the partial receives it (an array or a Collection)
     * @return list<mixed>
     */
    public static function collapse(iterable $scripts): array
    {
        $out = [];
        $first = [];
        $selectors = [];

        foreach ($scripts as $script) {
            if (!is_string($script)
                || !preg_match(self::FIRST_SELECTOR, $script, $m)
                || substr_count($script, $m[1]) !== 1) {
                $out[] = $script;

                continue;
            }

            $shape = md5(str_replace($m[1], '@selector@', $script));

            if (!isset($first[$shape])) {
                $first[$shape] = count($out);
                $selectors[$shape] = [$m[1]];
                $out[] = $script;

                continue;
            }

            $selectors[$shape][] = $m[1];
        }

        foreach ($first as $shape => $at) {
            if (count($selectors[$shape]) < 2) {
                continue;
            }

            $head = $selectors[$shape][0];
            $out[$at] = preg_replace(
                '~\$\(\'' . preg_quote($head, '~') . '\'\)\.off\(~',
                '$(\'' . implode(', ', $selectors[$shape]) . '\').off(',
                $out[$at],
                1
            );
        }

        return self::foldDialogHandlers($out);
    }

    /**
     * What is left after the fold above is one handler per row ACTION (delete, three
     * switches, two kicks...), and those handlers are the same ~2.4 KB of code that differ in
     * four values only: the selector list, the `_model` it posts, the confirm dialog's options
     * and the `_action` class. Scripts whose text is identical once those four are taken out
     * become one function (printed at the position of the first of them) plus a one-line call
     * each, so every element is still bound by the same code with the same values.
     * A script that does not have exactly that shape is left untouched.
     *
     * @param  list<mixed>  $scripts
     * @return list<mixed>
     */
    private static function foldDialogHandlers(array $scripts): array
    {
        $parts = [];
        $groups = [];

        foreach ($scripts as $i => $script) {
            $p = self::dialogParts($script);

            if ($p === null) {
                continue;
            }

            $parts[$i] = $p;
            $groups[md5($p['template'])][] = $i;
        }

        foreach ($groups as $members) {
            if (count($members) < 2) {
                continue;
            }

            $template = $parts[$members[0]]['template'];
            $open = '(function ($) {';
            $close = '})(jQuery);';
            $body = substr($template, strpos($template, $open) + strlen($open), strrpos($template, $close) - strpos($template, $open) - strlen($open));

            foreach ($members as $n => $i) {
                $p = $parts[$i];
                $call = 'window.__gridRowDialog(' . json_encode($p['selectors'], JSON_UNESCAPED_SLASHES) . ', ' . $p['model']
                    . ', {' . $p['config'] . '}, ' . json_encode($p['action'], JSON_UNESCAPED_SLASHES) . ");\n";

                $scripts[$i] = $n === 0
                    ? "\n(function (\$) {\n    window.__gridRowDialog = function (selectors, model, config, action) {" . $body
                        . "    };\n})(jQuery);\n" . $call
                    : $call;
            }
        }

        return $scripts;
    }

    /**
     * @return array{template: string, selectors: string, model: string, config: string, action: string}|null
     */
    private static function dialogParts($script): ?array
    {
        if (!is_string($script)) {
            return null;
        }

        $selector = '~\$\(\'((?:\.grid-row-action-[A-Za-z0-9]+(?:, )?)+)\'\)\.off\(\'click\'\)~';
        $model = '~Object\.assign\(data, (\{[^;\r\n]*\})\);~';
        $config = '~\$\.admin\.swal\(\{(.*?),?\s*preConfirm: function\(input\)~s';
        $action = '~_action: \'([^\']*)\',~';
        $tail = '}).then(function(result) {';

        foreach ([$selector, $model, $config, $action] as $pattern) {
            if (preg_match_all($pattern, $script) !== 1) {
                return null;
            }
        }

        if (substr_count($script, $tail) !== 1 || substr_count($script, 'window.__gridRowDialog') !== 0) {
            return null;
        }

        preg_match($selector, $script, $s);
        preg_match($model, $script, $m);
        preg_match($config, $script, $c);
        preg_match($action, $script, $a);

        $template = preg_replace_callback($selector, fn () => '$(selectors).off(\'click\')', $script);
        $template = preg_replace_callback($model, fn () => 'Object.assign(data, model);', $template);
        $template = preg_replace_callback($config, fn () => '$.admin.swal(Object.assign({}, config, {' . "\n            " . 'preConfirm: function(input)', $template);
        $template = preg_replace_callback($action, fn () => '_action: action,', $template);
        $template = str_replace($tail, '})).then(function(result) {', $template);

        return [
            'template'  => $template,
            'selectors' => $s[1],
            'model'     => $m[1],
            'config'    => trim($c[1]),
            'action'    => $a[1],
        ];
    }
}

<?php

declare(strict_types=1);

/**
 * Whether the test class in $source carries one of $groups at CLASS level: #[Group('x')] (with or without the namespace) or an `@group x` in the
 * text before the `class` keyword. A group on a method is not seen (the file stays in the base; the shipped phpunit.xml excludes the method).
 * tools/export-base.php drops the files this answers true for, and BaseTestsNeedNoModulesRatchetTest reads the tests the same way.
 *
 * @param list<string> $groups
 */
function base_test_class_has_group(string $source, array $groups): bool
{
    if (! preg_match('/^(?:final |abstract )*class\s+\w+/m', $source, $m, PREG_OFFSET_CAPTURE)) {
        return false;
    }
    $head = substr($source, 0, $m[0][1]);
    foreach ($groups as $group) {
        $q = preg_quote($group, '/');
        // the attribute alone on its line, or the annotation as a tag line of the docblock: the same words inside a sentence or a comment are not a group
        if (preg_match('/^\s*#\[(?:\\\\?PHPUnit\\\\Framework\\\\Attributes\\\\)?Group\(\s*\'' . $q . '\'\s*\)\]\s*$/m', $head)
            || preg_match('/^\s*\*\s*@group\s+' . $q . '\s*$/m', $head)) {
            return true;
        }
    }

    return false;
}

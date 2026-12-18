<?php

declare(strict_types=1);

/**
 * What of a server owner's local signing is in $tree: app/Features/signing-local.pub and every signature.local.json (paths relative to $tree).
 * Our published base must have none: a local public key in it would let whoever holds its secret sign changes to every buyer's modules.
 * tools/export-base.php refuses an export that this answers anything for.
 *
 * @return list<string>
 */
function local_signing_leftovers(string $tree): array
{
    $tree = rtrim(str_replace('\\', '/', $tree), '/');
    $found = [];
    if (is_file("{$tree}/app/Features/signing-local.pub")) {
        $found[] = 'app/Features/signing-local.pub';
    }
    if (is_dir($tree)) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tree, FilesystemIterator::SKIP_DOTS)) as $f) {
            if ($f->isFile() && $f->getFilename() === 'signature.local.json') {
                $found[] = substr(str_replace('\\', '/', $f->getPathname()), strlen($tree) + 1);
            }
        }
    }
    sort($found);

    return $found;
}

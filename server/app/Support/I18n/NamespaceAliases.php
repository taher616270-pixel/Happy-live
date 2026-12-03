<?php

declare(strict_types=1);

namespace App\Support\I18n;

/**
 * One feature's texts, however many names its code asks them by.
 *
 * The database keeps a module's texts under ONE namespace, the lower-case name of its folder (the importer reads folders: it cannot know what a
 * provider will call them, and a closed feature has no provider at all). The code asks for them by the name its provider registered with
 * `loadTranslationsFrom(.., 'word_filter')`, which is often another spelling (word_filter / wordfilter), and some features register two
 * (admin_positions and adminpositions). The loader looks a text up by the name it was asked, so a text the database held under the folder's
 * spelling never reached a module whose provider chose another: an admin's edit and every language that exists only in the database were lost.
 *
 * This maps a registered name to the database's name through the folder its hint path names (`Modules/<Folder>/Resources/lang`). A name that is
 * not a module's (the base, a package, a test's own folder) is its own database name.
 */
final class NamespaceAliases
{
    /** @var array<string, string> registered name => database name, for the hints given to the last call of for() */
    private array $map = [];

    /** @param array<string, string> $hints the loader's namespaces(): name => directory */
    public function __construct(array $hints)
    {
        foreach ($hints as $name => $path) {
            $folder = self::folderOf((string) $path);
            if ($folder !== null) {
                $this->map[(string) $name] = strtolower($folder);
            }
        }
    }

    /** the database's name for a name the code asked by */
    public function canonical(?string $name): ?string
    {
        if ($name === null || $name === '' || $name === '*') {
            return $name;
        }

        return $this->map[$name] ?? $name;
    }

    private static function folderOf(string $path): ?string
    {
        $real = realpath($path);
        $path = str_replace(chr(92), '/',$real !== false ? $real : $path);

        return preg_match('#/Modules/([^/]+)/Resources/lang/?$#', $path, $m) === 1 ? $m[1] : null;
    }
}

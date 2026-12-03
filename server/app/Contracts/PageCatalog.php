<?php

namespace App\Contracts;

use App\Models\Page;
use Illuminate\Support\Collection;

/**
 * Every public page of the product, one table. The five fixed pages belong to the base (their names never change, only their text);
 * a feature that lets the owner make more pages  creates them through here and so shares the table and the public URL
 * /page/{name}.
 */
interface PageCatalog
{
    /** @return list<string> about, privacy, terms, child-safety, delete-account */
    public function systemNames(): array;

    public function isSystem(string $name): bool;

    public function find(string $name): ?Page;

    /** The page's text in $locale (Arabic in `content`, any other language in `content_en`), the app name put in; null when there is no such page. */
    public function render(string $name, ?string $locale = null): ?string;

    public function publicUrl(string $name): string;

    /** @return Collection<int, Page> the pages that are not one of the fixed five */
    public function custom(): Collection;

    /** @throws \Illuminate\Validation\ValidationException a name that is not a slug, is taken, or is one of the fixed five */
    public function createCustom(string $name, string $content, ?string $contentEn = null): Page;

    /**
     * @param  array{name?: string, content?: string|null, content_en?: string|null}  $data
     * @throws \Illuminate\Validation\ValidationException the fixed five cannot be renamed or turned custom
     */
    public function updateCustom(int $id, array $data): Page;

    /** @throws \Illuminate\Validation\ValidationException one of the fixed five cannot be deleted */
    public function deleteCustom(int $id): void;
}

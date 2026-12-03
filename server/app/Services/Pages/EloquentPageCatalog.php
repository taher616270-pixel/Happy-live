<?php

namespace App\Services\Pages;

use App\Contracts\PageCatalog;
use App\Models\Page;
use App\Support\LegalDocuments;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class EloquentPageCatalog implements PageCatalog
{
    public const SYSTEM = ['about', 'privacy', 'terms', 'child-safety', 'delete-account'];

    public function systemNames(): array
    {
        return self::SYSTEM;
    }

    public function isSystem(string $name): bool
    {
        return in_array($name, self::SYSTEM, true);
    }

    public function find(string $name): ?Page
    {
        return Page::query()->where('name', $name)->orderBy('id')->first();
    }

    public function render(string $name, ?string $locale = null): ?string
    {
        $page = $this->find($name);
        if ($page === null) {
            return null;
        }

        $locale = \App\Models\Language::resolve($locale ?: app()->getLocale());
        $text = LegalDocuments::pageText($page, $locale);

        // cleaned again on the way out: a row written before the save-time cleaning, or by a raw query, is never shown as it was stored
        return \App\Support\HtmlSanitizer::clean(LegalDocuments::fill($text, $locale));
    }

    public function publicUrl(string $name): string
    {
        return url('/page/' . $name);
    }

    public function custom(): Collection
    {
        return Page::query()->where('is_system', 0)->orderBy('id')->get();
    }

    public function createCustom(string $name, string $content, ?string $contentEn = null): Page
    {
        $this->assertFreeSlug($name);

        return Page::create(['name' => $name, 'content' => $content, 'content_en' => $contentEn, 'is_system' => 0]);
    }

    public function updateCustom(int $id, array $data): Page
    {
        $page = Page::query()->findOrFail($id);
        $this->refuseSystem($page);
        if (isset($data['name']) && $data['name'] !== $page->name) {
            $this->assertFreeSlug($data['name']);
        }
        $page->update(array_intersect_key($data, array_flip(['name', 'content', 'content_en'])));

        return $page;
    }

    public function deleteCustom(int $id): void
    {
        $page = Page::query()->findOrFail($id);
        $this->refuseSystem($page);
        $page->delete();
    }

    private function refuseSystem(Page $page): void
    {
        if ($page->is_system || $this->isSystem((string) $page->name)) {
            throw ValidationException::withMessages(['name' => __('A fixed page cannot be renamed or deleted.')]);
        }
    }

    private function assertFreeSlug(string $name): void
    {
        if (preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $name) !== 1) {
            throw ValidationException::withMessages(['name' => __('The page name must be lowercase letters, digits and dashes.')]);
        }
        if ($this->isSystem($name) || Page::query()->where('name', $name)->exists()) {
            throw ValidationException::withMessages(['name' => __('This page name is already taken.')]);
        }
    }
}

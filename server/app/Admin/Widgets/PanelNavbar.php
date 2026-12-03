<?php

declare(strict_types=1);

namespace App\Admin\Widgets;

use Encore\Admin\Widgets\Navbar;
use Encore\Admin\Widgets\Navbar\RefreshButton;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Contracts\Support\Renderable;

/**
 * The header's navbar, drawn the same however many times it is rendered. laravel-admin's Navbar::render('right') pushes a new RefreshButton into the navbar on every call,
 * and the panel's bootstrap file (which runs on every request) pushes the language menu again each time; the navbar object lives as long as the process, so a
 * long-running server grew the header by one refresh button and one language menu per page opened (2, 3, 4...), while a fresh PHP process per request hides it.
 * ONLY the two elements that repeat that way are held to one (ONCE); everything else a feature adds (a text, an HtmlString, a view, a dropdown, two of the same class)
 * is added exactly as given, as many times as it is added.
 */
class PanelNavbar extends Navbar
{
    /** the classes that are put in on every request and so are kept once */
    private const ONCE = [RefreshButton::class, LanguageMenu::class];

    private bool $refreshAdded = false;

    public function left($element)
    {
        return $this->has('left', $element) ? $this : parent::left($element);
    }

    public function right($element)
    {
        return $this->has('right', $element) ? $this : parent::right($element);
    }

    public function render($part = 'right')
    {
        if ($part === 'right' && ! $this->refreshAdded) {
            $this->refreshAdded = true;
            $this->right(new RefreshButton());
        }

        if (! isset($this->elements[$part]) || $this->elements[$part]->isEmpty()) {
            return '';
        }

        return $this->elements[$part]->map(function ($element) {
            if ($element instanceof Htmlable) {
                return $element->toHtml();
            }

            return $element instanceof Renderable ? $element->render() : (string) $element;
        })->implode('');
    }

    private function has(string $part, mixed $element): bool
    {
        if (! is_object($element) || ! in_array($element::class, self::ONCE, true)) {
            return false;
        }

        return $this->elements[$part]->contains(fn ($held) => is_object($held) && $held::class === $element::class);
    }
}

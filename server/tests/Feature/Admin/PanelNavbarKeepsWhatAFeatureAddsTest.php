<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Admin\Widgets\LanguageMenu;
use App\Admin\Widgets\PanelNavbar;
use Encore\Admin\Widgets\Navbar\RefreshButton;
use Illuminate\Support\HtmlString;
use Tests\TestCase;

/**
 * The panel's navbar keeps ONLY the two elements that repeat on every request (the refresh button and the language menu) to one. What a feature adds, a text, two
 * HtmlString, a view, is drawn as given: a text followed by an object must not break the header, and a second element of the same class must not vanish.
 */
class PanelNavbarKeepsWhatAFeatureAddsTest extends TestCase
{
    public function test_a_text_then_an_object_then_render_works(): void
    {
        $navbar = new PanelNavbar();
        $navbar->right('<li id="text-one">one</li>');
        $navbar->right(new HtmlString('<li id="html-one">h1</li>'));   // an object after a text: it was a TypeError (a string has no ::class)

        $html = $navbar->render();

        $this->assertStringContainsString('id="text-one"', $html);
        $this->assertStringContainsString('id="html-one"', $html);
        $this->assertSame(1, substr_count($html, 'container-refresh"'));
    }

    public function test_two_elements_of_the_same_class_both_show(): void
    {
        $navbar = new PanelNavbar();
        $navbar->right(new HtmlString('<li id="html-one">h1</li>'));
        $navbar->right(new HtmlString('<li id="html-two">h2</li>'));
        $navbar->left(new HtmlString('<li id="left-a">a</li>'));
        $navbar->left(new HtmlString('<li id="left-b">b</li>'));

        $right = $navbar->render();
        $left = $navbar->render('left');

        $this->assertSame(1, substr_count($right, 'id="html-one"'));
        $this->assertSame(1, substr_count($right, 'id="html-two"'), 'the second HtmlString does not vanish');
        $this->assertSame(1, substr_count($left, 'id="left-a"'));
        $this->assertSame(1, substr_count($left, 'id="left-b"'));
    }

    public function test_a_text_added_twice_is_drawn_twice_and_a_second_render_is_the_same(): void
    {
        $navbar = new PanelNavbar();
        $navbar->right('<li id="text-one">one</li>');
        $navbar->right('<li id="text-one">one</li>');

        $first = $navbar->render();

        $this->assertSame(2, substr_count($first, 'id="text-one"'));
        $this->assertSame($first, $navbar->render());
    }

    public function test_the_two_elements_that_repeat_are_still_kept_once(): void
    {
        $navbar = new PanelNavbar();
        $navbar->right(new LanguageMenu());
        $navbar->right('<li>text</li>');
        $navbar->right(new LanguageMenu());
        $navbar->right(new RefreshButton());
        $navbar->right(new RefreshButton());

        $html = $navbar->render();

        $this->assertSame(1, substr_count($html, 'fa-language'));
        $this->assertSame(1, substr_count($html, 'container-refresh"'));
    }
}

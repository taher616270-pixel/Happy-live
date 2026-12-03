<?php

namespace App\Admin\Fields;

use Encore\Admin\Form\Field\Html as BaseHtml;

/**
 * A block of the screen's own markup inside a form, on the kit grid (form engine): with a label it is a kit field across both columns, without one
 * it is a full-width cell; plain() prints the markup as it is (a fieldset's opening excepted, see fieldsetOnTheKit()). The markup is the screen's own, as laravel-admin prints it.
 */
class Html extends BaseHtml
{
    public function render()
    {
        if ($this->html instanceof \Closure) {
            $this->html = $this->html->call($this->form->model(), $this->form);
        }

        if ($this->plain) {
            return self::fieldsetOnTheKit((string) $this->html);
        }

        return view('admin::form.html', ['label' => $this->label, 'html' => $this->html])->render();
    }

    /**
     * Form::fieldset() opens a group with markup of its own (inline #eee / #fff styles, a collapse link) through a plain html field; that opening
     * is drawn as a kit group instead - a heading across the grid and the group's fields on a grid of their own. Its closing markup is unchanged.
     */
    private static function fieldsetOnTheKit(string $html): string
    {
        if (! preg_match('#^\s*<div>\s*<div style="height: 20px;.*?<a data-toggle="collapse" href="\#(fieldset-[0-9a-f]+)"[^>]*>\s*<i[^>]*></i>(?:&nbsp;)*(.*?)\s*</a>.*?<div class="collapse in" id="\1">\s*$#s', $html, $m)) {
            return $html;
        }

        return '<div class="pnl-fieldset span-2"><h3 class="pnl-fieldset__title">' . $m[2] . '</h3><div class="pnl-fgrid" id="' . $m[1] . '">';
    }
}

<?php

declare(strict_types=1);

namespace App\Admin\Actions;

use Encore\Admin\Actions\RowAction;

/**
 * A row-menu entry (the three dots of a list row) that only opens a page: a report or a profile of the row. A feature registers it
 * in UserRowActions with the page's own URL and label; the page keeps its own permission check, this entry is only a link.
 *
 *   UserRowActions::register('charge-reports', 'payment', fn ($row) => new LinkRowAction(__('Charge reports'), url('admin/user-charges-report/' . $row->id)), null, 30, fn () => Admin::user()->can(...), ['users']);
 */
final class LinkRowAction extends RowAction
{
    public function __construct(private readonly string $label, private readonly string $url)
    {
        parent::__construct();
    }

    public function name()
    {
        return e($this->label);
    }

    public function href()
    {
        return e($this->url);
    }
}

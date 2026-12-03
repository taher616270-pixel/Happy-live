<?php

namespace Modules\Mall\Admin\Controllers;

use App\Admin\Controllers\MainController;
use Encore\Admin\Layout\Content;

/**
 * voice-room/meow-live-backend#714: "Ware Management" is gone; its screen is the one products screen, /admin/wares
 * (WareController). The old addresses stay so a saved link or an old bookmark still lands: a page redirects (302) to the same
 * thing on the products screen, a write verb redirects with 308 (method and body kept). The permission check is the route's own
 * (EnforceResourcePermission, MainController::getMiddleware) and again on the screen the redirect lands on.
 */
class WareTabController extends MainController
{
    public $permission_name = 'store';

    public function index(Content $content, $type = null)
    {
        return redirect()->to($this->products('', $type ?? request()->query('type')), 302);
    }

    public function create(Content $content, $type = null)
    {
        return redirect()->to($this->products('/create', $type ?? request()->query('type')), 302);
    }

    public function show($id, Content $content)
    {
        return redirect()->to($this->products('/' . $this->id($id)), 302);
    }

    public function edit($id, Content $content)
    {
        return redirect()->to($this->products('/' . $this->id($id) . '/edit'), 302);
    }

    public function store()
    {
        return redirect()->to($this->products(''), 308);
    }

    public function update($id)
    {
        return redirect()->to($this->products('/' . $this->id($id)), 308);
    }

    public function destroy($id)
    {
        return redirect()->to($this->products('/' . $this->id($id)), 308);
    }

    private function id($id): int
    {
        return (int) $id;
    }

    /** the products screen's address; the kind rides along only as a whole number */
    private function products(string $path, $type = null): string
    {
        $url = url('admin/wares' . $path);

        return is_numeric($type) ? $url . '?type=' . (int) $type : $url;
    }
}

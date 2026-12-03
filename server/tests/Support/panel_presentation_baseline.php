<?php

declare(strict_types=1);

// Rewrites tests/baselines/panel-presentation-ratchet.json from the tree: what still draws the panel outside the kit. Run it after something
// moved onto the kit; the ceilings only go down (PanelHasOnePresentationTest refuses anything that got worse or new).
require_once __DIR__ . '/PanelPresentationScanner.php';

$root = dirname(__DIR__, 2);
$data = [
    'about' => 'docs/PANEL-UI-KIT.md: the panel has ONE presentation, the kit. injections = Admin::style/script/css/js calls per file; libraries = the directories allowed under public/vendor; views = legacy markers per admin view. Ceilings only go down. Rebuild with php tests/Support/panel_presentation_baseline.php',
    'exception' => ['app/Admin/bootstrap.php' => "Admin::js(asset('js/laravel_admin.js')) is the panel registering its own script (PanelAssets drops it from the page for the body-js bundle), not a screen injecting one"],
    'engine' => [
        'bootstrap 3 (css + js)' => 'the laravel-admin engine: its own classes and widgets (modals, dropdowns, tabs) call it - stays until the base and the features are done; a base view may not use more of it than its ceiling',
        'jQuery 2.1.4 + jquery-ui' => 'the laravel-admin engine: laravel-admin.js, jquery-pjax, the form widgets and select2 / toastr / SweetAlert / datetimepicker run on it - same rule',
        'iCheck' => 'inside the laravel-admin package (RowSelector, Form Footer, CheckFilter, BelongsTo, the checkbox / radio presenters): not touched, so the grid row selection and the bulk actions stay safe - same rule',
        'AdminLTE (css, skin, app.min.js, slimscroll)' => 'the laravel-admin shell the kit still sits in - same rule',
        'public/css/engine-skin.css' => 'the skin of the laravel-admin engine: the rules that restyle the Bootstrap 3 / AdminLTE markup it prints (pagination, boxes, form-horizontal, filter box, modals, the phone layer). The one stylesheet of the base besides the kit; a rule about one feature screen lives in that feature',
        'font-awesome 4' => 'the glyph names the package and the features print - same rule',
    ],
    'libraries' => Tests\Support\PanelPresentationScanner::libraries($root),
    'injections' => Tests\Support\PanelPresentationScanner::injections($root),
    'css' => Tests\Support\PanelPresentationScanner::legacyCss($root),
    'views' => Tests\Support\PanelPresentationScanner::views($root),
];
file_put_contents($root . '/tests/baselines/panel-presentation-ratchet.json', json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
echo count($data['injections']), " files inject, ", count($data['views']), " views with legacy markup, ", count($data['libraries']), " libraries\n";

<?php

declare(strict_types=1);

// Writes two pages that draw every component of the panel UI kit once, for tools/panel-assets/css-conflicts.mjs:
//   <out>/kit-with-legacy.html   the stylesheets in the order the panel's layout loads them (css-pre, css-base, the theme tokens, css-ui)
//   <out>/kit-alone.html         the theme tokens and css-ui only
// The script compares, for every element, what the kit's own rules declare with what the browser ends up computing in each page: a difference is a
// legacy rule (Bootstrap 3, AdminLTE, laravel-admin, admin.css ...) that wins over the kit.
//
// php tools/panel-assets/kit-harness.php <out dir>

$root = dirname(__DIR__, 2);
require $root . '/vendor/autoload.php';
$app = require $root . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ViewErrorBag;

$out = $argv[1] ?? ($root . '/storage/kit-harness');
@mkdir($out, 0777, true);
View::share('errors', new ViewErrorBag());
app()->instance('request', Illuminate\Http\Request::create('/admin', 'GET'));

$manifest = json_decode((string) file_get_contents($root . '/public/build/panel/manifest.json'), true);
$bundle = fn (string $name) => '/build/panel/' . ($manifest['bundles'][$name]['file'] ?? $manifest[$name]['file']);

$kit = <<<'BLADE'
<main><div><div class="pnl-content">
<x-panel.page-head title="Kit" description="Every component of the kit, once"><x-slot:actions><x-panel.button variant="primary" icon="fa fa-plus">New</x-panel.button><x-panel.button>Export</x-panel.button></x-slot:actions></x-panel.page-head>

<x-panel.tabs label="Tabs"><x-panel.tab pane="p1" icon="fa fa-users" active>One</x-panel.tab><x-panel.tab pane="p2" badge="3">Two</x-panel.tab></x-panel.tabs>

<x-panel.stat-grid dense>
  <x-panel.stat-card label="Users" value="12,480" icon="fa fa-users" delta="+4.2%" hint="vs last week" href="/admin/users" />
  <x-panel.stat-card label="Online" value="342" tone="info" icon="fa fa-signal" />
  <x-panel.stat-card label="New today" value="86" tone="success" icon="fa fa-user-plus" delta="+12" :spark="[1,4,2,6,3,8,5]" />
  <x-panel.stat-card label="Banned" value="41" tone="danger" icon="fa fa-ban" delta="-3" invert />
  <x-panel.stat-card label="Loading" loading />
  <x-panel.stat-card label="Admins" value="7" tone="warning" icon="fa fa-shield" />
</x-panel.stat-grid>

<div class="pnl-grid pnl-grid--home">
  <x-panel.chart-card icon="fa fa-line-chart" title="Signups" subtitle="This month" canvas="kitChart" height="md"><x-slot:header><div class="pnl-seg"><button aria-pressed="true">7</button><button aria-pressed="false">30</button></div></x-slot:header></x-panel.chart-card>
  <x-panel.card icon="fa fa-pie-chart" title="Online"><div class="pnl-donut"><div class="pnl-donut__ring"><canvas></canvas><div class="pnl-donut__center"><b>12</b><span>Users</span></div></div><ul class="pnl-legend pnl-legend--col"><li style="--c:var(--success)"><span><i></i>Online</span><b>3</b></li><li style="--c:var(--chart-6)"><span><i></i>Offline</span><b>9</b></li></ul></div></x-panel.card>
</div>

<x-panel.card icon="fa fa-trophy" title="Rank"><ol class="pnl-rank pnl-rank--users"><li><span class="pnl-rank__who"><span class="pnl-rank__av"></span><span>Ann</span></span><b>10</b><span class="pnl-rank__bar"><i style="--w:80%"></i></span></li></ol></x-panel.card>

<x-panel.alert tone="info">An information</x-panel.alert><x-panel.alert tone="danger">A problem</x-panel.alert>

<x-panel.card flush title="Table">
  <div class="pnl-toolbar">
    <x-panel.find id="kit-find" action="/admin/users" search="__search__" value="ann" placeholder="Search" :chips="[['Country','Country A','/admin/users']]" clear="/admin/users">
      <div class="filter-field"><label>Country</label><div class="filter-field__control"><select class="form-control"><option>Country A</option></select></div></div>
      <div class="filter-field"><label>Name</label><div class="filter-field__control"><div class="input-group"><input class="form-control" value="x"></div></div></div>
    </x-panel.find>
    <span class="pnl-toolbar__sp"></span>
    <x-panel.menu label="More"><a href="#"><i class="fa fa-eye"></i>View</a><hr><button type="button" class="danger"><i class="fa fa-ban"></i>Ban</button></x-panel.menu>
  </div>
  <div class="pnl-tablewrap"><table class="pnl-table pnl-table--stack"><thead><tr><th>User</th><th>Status</th><th class="num">Points</th></tr></thead>
    <tbody><tr><td data-label="User"><span class="pnl-ucell"><span class="pnl-ucell__av"></span><span><bdi class="pnl-ucell__name">Ann</bdi><span class="pnl-ucell__ids">ID 1</span></span></span></td><td data-label="Status"><x-panel.badge tone="success" dot>Active</x-panel.badge></td><td data-label="Points" class="num"><bdi dir="ltr">1,200</bdi></td></tr></tbody></table></div>
  <x-slot:foot><span>1 to 1 of 1</span><nav class="pnl-pager"><span class="is-active">1</span><a href="#">2</a></nav></x-slot:foot>
</x-panel.card>

<form class="pnl-form">
<x-panel.form-section title="Profile" icon="fa fa-user" description="What others see">
  <x-panel.field label="Name" for="k-name" required hint="Shown on the card"><input id="k-name" class="pnl-input" value="Ann"></x-panel.field>
  <x-panel.field label="Country" for="k-c"><div class="pnl-selectwrap"><select id="k-c" class="pnl-select"><option>Country A</option></select></div></x-panel.field>
  <x-panel.field label="About" for="k-a" error="Too long"><textarea id="k-a" class="pnl-textarea is-invalid"></textarea></x-panel.field>
  <x-panel.switch-item id="k-s" name="s" label="Active" description="An inactive user cannot sign in." :checked="true" />
</x-panel.form-section>
<x-panel.save-bar cancel="/admin/users" />
</form>

<x-panel.empty title="Nothing here" icon="fa fa-inbox">Add the first one.</x-panel.empty>
<x-panel.chip-group :chips="[['Status','Active','#']]" clear="#" />
<x-panel.detail-list :items="[['Name','Ann'],['ID','12','id'],['Status',['Active','success'],'badge']]" />
<x-panel.timeline :items="[['time'=>'2026-10-25 10:00','title'=>'Banned','body'=>'Spam','tone'=>'danger']]" />
<x-panel.code text="curl -X GET https://example.com" lang="cURL" block copy />
<x-panel.avatar name="Ann" />
<x-panel.profile-header title="Ann" :meta="[['fa fa-hashtag','123',true]]" :badges="[['Pro','accent']]" :stats="[['Followers','10']]" />
</div></div></main>
<div class="pnl-pop is-open" data-pop><button class="pnl-btn">Pop</button><div class="pnl-menu"><a href="#">One</a></div></div>
BLADE;

$body = Blade::render($kit);
$tokens = view('css.theme-tokens')->render();
$link = fn (string $href) => '<link rel="stylesheet" href="' . $href . '">';

$page = function (string $head, string $theme) use ($body): string {
    return "<!DOCTYPE html><html lang=\"en\" dir=\"ltr\" class=\"ltr\"><head><meta charset=\"utf-8\"><meta name=\"viewport\" content=\"width=device-width, initial-scale=1\"><title>kit</title>{$head}<style>html{overflow-y:scroll}</style></head>"
        . '<body class="hold-transition skin-black-light sidebar-mini"><div id="pjax-container">' . $body . '</div></body></html>';
};

foreach (['light', 'dark'] as $theme) {
    file_put_contents("$out/kit-with-legacy-$theme.html", $page(
        $link($bundle('css-pre')) . $link($bundle('css-base')) . $tokens . $link($bundle('css-ui')),
        $theme
    ));
    file_put_contents("$out/kit-alone-$theme.html", $page($tokens . $link($bundle('css-ui')), $theme));
}
echo "written to $out\n";

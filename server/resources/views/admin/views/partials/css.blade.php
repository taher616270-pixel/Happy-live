{{-- css-pre: engine-skin.css + every form widget's css (laravel-admin registers them all on every page), in the
     order they had; css-base: bootstrap ... AdminLTE + viewer. The skin stays a file of its own (ADMIN_SKIN). --}}
@foreach(\App\Admin\Support\PanelAssets::arrange($css, ['css-pre', 'css-base']) as $c)
    @if($c instanceof \Illuminate\Support\HtmlString)
        {!! $c !!}
    @else
        <link rel="stylesheet" href="{{ admin_asset("$c") }}">
    @endif
@endforeach

@include('css.theme-tokens')

{{-- css-ui: the kit (panel-kit, panel-shell), in the head so a screen's own inline style block can still override it. select2 and the phone field are in panel-widgets.css.
     admin-mobile.js is in body-js. --}}
{!! \App\Admin\Support\PanelAssets::tag('css-ui') !!}


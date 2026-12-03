{{--
    Rendered twice per page by the layout (vendor/admin/index.blade.php):
      position 'head'   - Admin::$headerJs entries plus the inline helpers other
                          scripts call before the footer (initDynamicFieldsScript, ...).
      position 'footer' - Admin::js(): the laravel-admin base libraries as the
                          body-js bundle, then whatever the page registered itself.
    The libraries both used to repeat (viewer, intl-tel-input, admin-utils)
    are in the head-js bundle once; a heavy one loads on demand (panelLoadScript in public/js/panel-lazy.js).
--}}
@php($position = $position ?? 'footer')
@if($position === 'head')
@include('admin.partials.panel-i18n')
@foreach(\App\Admin\Support\PanelAssets::withoutBundled($js, ['head-js']) as $j)
<script src="{{ admin_asset("$j") }}"></script>
@endforeach
@else
@foreach(\App\Admin\Support\PanelAssets::arrange($js, ['body-js', 'form-js']) as $j)
@if($j instanceof \Illuminate\Support\HtmlString)
{!! $j !!}
@else
<script src="{{ admin_asset("$j") }}"></script>
@endif
@endforeach
@endif

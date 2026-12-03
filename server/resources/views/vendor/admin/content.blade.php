@extends('admin::index', ['header' => strip_tags($header)])

@section('content')
    <section class="content-header">
        <x-panel.breadcrumb :items="\App\Admin\Support\PanelBreadcrumb::trail($header, (array) ($breadcrumb ?? []))" />
        <h1 class="pnl-sr">{!! $header ?: trans('admin.title') !!}</h1>
    </section>

    <section class="content">

        @include('admin::partials.alerts')
        @include('admin::partials.exception')
        @include('admin::partials.toastr')

        @if($_view_)
            @include($_view_['view'], $_view_['data'])
        @else
            {!! $_content_ !!}
        @endif

    </section>
@endsection

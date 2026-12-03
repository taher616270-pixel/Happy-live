@php \App\Admin\Support\GridFind::requested((string) $label . ' (<)', (string) $name); @endphp
<div class="filter-field">
    <label>{{$label}}&nbsp;(&lt;)</label>
    <div class="filter-field__control">
        @include($presenter->view())
    </div>
</div>

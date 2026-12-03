@php \App\Admin\Support\GridFind::requested((string) $label, (string) $name, isset($options) && is_array($options) ? $options : null); @endphp
<div class="filter-field">
    <label>{{$label}}</label>
    <div class="filter-field__control">
        @include($presenter->view())
    </div>
</div>

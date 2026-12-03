{{-- The grid's search field is part of the panel's one search-and-filter bar (<x-panel.find>, drawn by grid/table.blade.php): this view only reports
     what the field needs and draws nothing itself. --}}
@php \App\Admin\Support\GridFind::search((string) $key, (string) $value, $placeholder !== null && $placeholder !== '' ? (string) $placeholder : null); @endphp

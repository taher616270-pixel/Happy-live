{{-- The grid's filter fields. They are drawn inside the panel's one search-and-filter bar (<x-panel.find>, from grid/table.blade.php): this view
     prints only the fields, in the order the grid declared them, and reports the form's address; the bar owns the form, the Apply and Reset buttons,
     and the chips of the filters that are on. Every Grid\Filter of the panel renders through this file, so the shape lives here and nowhere else. --}}
@php \App\Admin\Support\GridFind::filters((string) $action, (string) $filterID); @endphp
@foreach($layout->columns() as $column)
    @foreach($column->filters() as $filter)
        {!! $filter->render() !!}
    @endforeach
@endforeach

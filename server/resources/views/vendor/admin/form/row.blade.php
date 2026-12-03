{{-- A row of a laravel-admin form (form engine): its fields on the kit grid; a field as wide as the row takes both columns. --}}
@foreach ($fields as $field)
    <div @class(['pnl-frow__cell', 'span-2' => (int) $field['width'] >= 12])>{!! $field['element']->render() !!}</div>
@endforeach

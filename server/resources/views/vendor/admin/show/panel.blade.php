{{-- A laravel-admin Show page on the panel kit: one card whose head carries the title and the List / Edit / Delete buttons (the tools used to float
     over the title) and whose body is the kit's label / value list (show/field draws each row). Needs: $title, $tools, $fields. --}}
@php $toolsHtml = \App\Admin\Support\ShowTools::kit(trim((string) $tools)); @endphp
<x-panel.card class="pnl-showcard" :title="$title">
    @if ($toolsHtml !== '')
        <x-slot:actions>{!! $toolsHtml !!}</x-slot:actions>
    @endif
    <dl class="pnl-dl pnl-dl--2">
        @foreach ($fields as $field)
            {!! $field->render() !!}
        @endforeach
    </dl>
</x-panel.card>

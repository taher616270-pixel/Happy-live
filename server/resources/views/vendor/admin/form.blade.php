{{-- The form engine (design: the panel kit, form-engine/SPEC.md): every laravel-admin create/edit page is one kit card
     with the fields on a two-column grid (one under 720), the summary of what failed above it and the sticky save bar under it. Tabs, rows,
     fields and the footer are the kit's too (resources/views/vendor/admin/form/*). No box, no form-group. --}}
<div class="pnl-formpage">
    {!! $form->open() !!}
        <x-panel.error-summary :items="\App\Admin\Form\KitField::summary($errors ?? null)" />
        @php $tools = trim($form->renderTools()); @endphp
        <x-panel.card class="pnl-formcard">
            @if ($tools !== '')
                <x-slot:actions>{!! $tools !!}</x-slot:actions>
            @endif
            @if (! $tabObj->isEmpty())
                @include('admin::form.tab', compact('tabObj'))
            @elseif ($form->hasRows())
                <div class="fields-group pnl-fgrid">
                    @foreach ($form->getRows() as $row)
                        {!! $row->render() !!}
                    @endforeach
                </div>
            @elseif (count($layout->columns()) > 1)
                <div @class(['fields-group', 'pnl-fcols', 'pnl-fcols--aside' => count($layout->columns()) === 2 && $layout->columns()->first()->width() <= 4])>
                    @foreach ($layout->columns() as $column)
                        <div class="pnl-form">
                            @foreach ($column->fields() as $field)
                                {!! $field->render() !!}
                            @endforeach
                        </div>
                    @endforeach
                </div>
            @else
                <div class="fields-group pnl-fgrid">
                    @foreach ($layout->columns() as $column)
                        @foreach ($column->fields() as $field)
                            {!! $field->render() !!}
                        @endforeach
                    @endforeach
                </div>
            @endif
        </x-panel.card>
        {!! $form->renderFooter() !!}
        @foreach ($form->getHiddenFields() as $field)
            {!! $field->render() !!}
        @endforeach
    {!! $form->close() !!}
</div>

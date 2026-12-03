{{-- A has-many block of a laravel-admin form (form engine): a section across the grid, each sub-form a kit card of its own fields, the remove and
     add buttons from the kit. The classes laravel-admin's add/remove script finds (#has-many-<column>, .add, .remove, .has-many-<column>-form(s),
     template.<column>-tpl) are kept. --}}
<section class="pnl-hasmany span-2" id="has-many-{{ $column }}">
    <h3 class="pnl-hasmany__title">{{ $label }}</h3>
    <div class="pnl-hasmany__list has-many-{{ $column }}-forms">
        @foreach ($forms as $pk => $form)
            <div class="pnl-hasmany__item has-many-{{ $column }}-form fields-group">
                <div class="pnl-fgrid">
                    @foreach ($form->fields() as $field)
                        {!! $field->render() !!}
                    @endforeach
                </div>
                @if ($options['allowDelete'])
                    <button type="button" class="pnl-btn pnl-btn--ghost pnl-btn--sm pnl-btn--danger-text remove"><i class="fa fa-trash" aria-hidden="true"></i><span>{{ trans('admin.remove') }}</span></button>
                @endif
            </div>
        @endforeach
    </div>
    <template class="{{ $column }}-tpl">
        <div class="pnl-hasmany__item has-many-{{ $column }}-form fields-group">
            <div class="pnl-fgrid">{!! $template !!}</div>
            <button type="button" class="pnl-btn pnl-btn--ghost pnl-btn--sm pnl-btn--danger-text remove"><i class="fa fa-trash" aria-hidden="true"></i><span>{{ trans('admin.remove') }}</span></button>
        </div>
    </template>
    @if ($options['allowCreate'])
        <button type="button" class="pnl-btn pnl-btn--secondary pnl-btn--sm add"><i class="fa fa-plus" aria-hidden="true"></i><span>{{ trans('admin.new') }}</span></button>
    @endif
</section>

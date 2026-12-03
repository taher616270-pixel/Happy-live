{{-- A has-many block drawn as a table (useTable(); form engine): a section across the grid with the rows as kit tiles (a gallery of pictures reads
     as a row of thumbs, a list of fields as a row of inputs), the remove and add buttons from the kit. The classes laravel-admin's add/remove script
     finds are kept (#has-many-<column>, .add, .remove, .has-many-<column>-form(s), template.<column>-tpl). --}}
<section class="pnl-hasmany pnl-hasmany--tiles span-2" id="has-many-{{ $column }}">
    <h3 class="pnl-hasmany__title">{{ $label }}</h3>
    @if (! count($forms) && ! $options['allowCreate'])
        <p class="pnl-hint">{{ __('Nothing here yet') }}</p>
    @endif
    <div class="pnl-hasmany__list has-many-{{ $column }}-forms">
        @foreach ($forms as $pk => $form)
            <div class="pnl-hasmany__item has-many-{{ $column }}-form fields-group">
                @foreach ($form->fields() as $field)
                    @if (is_a($field, \Encore\Admin\Form\Field\Hidden::class))
                        {!! $field->render() !!}
                    @else
                        {!! $field->setLabelClass(['hidden'])->setWidth(12, 0)->render() !!}
                    @endif
                @endforeach
                @if ($options['allowDelete'])
                    <button type="button" class="pnl-btn pnl-btn--ghost pnl-btn--sm pnl-btn--danger-text remove"><i class="fa fa-trash" aria-hidden="true"></i><span>{{ trans('admin.remove') }}</span></button>
                @endif
            </div>
        @endforeach
    </div>
    <template class="{{ $column }}-tpl">
        <div class="pnl-hasmany__item has-many-{{ $column }}-form fields-group">
            {!! $template !!}
            <button type="button" class="pnl-btn pnl-btn--ghost pnl-btn--sm pnl-btn--danger-text remove"><i class="fa fa-trash" aria-hidden="true"></i><span>{{ trans('admin.remove') }}</span></button>
        </div>
    </template>
    @if ($options['allowCreate'])
        <button type="button" class="pnl-btn pnl-btn--secondary pnl-btn--sm add"><i class="fa fa-plus" aria-hidden="true"></i><span>{{ trans('admin.new') }}</span></button>
    @endif
</section>

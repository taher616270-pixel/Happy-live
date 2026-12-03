{{-- A belongsTo / belongsToMany field (form engine): the kit field around laravel-admin's picker - the hidden select it fills and the grid it
     opens to choose from (the grid is the kit table). multiple = belongsToMany. --}}
@php $kit = \App\Admin\Form\KitField::props(get_defined_vars(), $errors ?? null); $multiple = $multiple ?? false; @endphp
<x-panel.field :label="$kit['label']" :for="$kit['for']" :hint="$kit['hint']" :error="$kit['error']" :required="$kit['required']" :hide-label="$kit['hideLabel']" span>
    @unless ($multiple)<input type="hidden" name="{{ $name }}"/>@endunless
    <select class="pnl-select {{ $class }} hide" id="{{ $id }}" name="{{ $name }}{{ $multiple ? '[]' : '' }}" @if ($multiple) multiple="multiple" @endif {!! $attributes !!}>
        @unless ($multiple)<option value=""></option>@endunless
        @foreach ($options as $select => $option)
            <option value="{{ $select }}" @selected($multiple ? in_array($select, (array) old($column, $value)) : $select == old($column, $value))>{{ $option }}</option>
        @endforeach
    </select>
    @if ($multiple)<input type="hidden" name="{{ $name }}[]" />@endif
    <div class="{{ $multiple ? 'belongstomany' : 'belongsto' }}-{{ $class }}">
        {!! $grid->render() !!}
        <template class="empty">@include('admin::grid.empty-grid')</template>
    </div>
</x-panel.field>

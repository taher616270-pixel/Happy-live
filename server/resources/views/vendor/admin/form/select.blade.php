{{-- A select of a laravel-admin form (form engine): the kit field around the select; laravel-admin's picker (search, ajax, load) keeps working on
     its class and is skinned as the kit listbox (pnl-dd) by the theme layer. optionImages = [value => picture url] puts a picture before an option
     (a feature's select with pictures, e.g. flags). --}}
@php $kit = \App\Admin\Form\KitField::props(get_defined_vars(), $errors ?? null); @endphp
<x-panel.field :label="$kit['label']" :for="$kit['for']" :hint="$kit['hint']" :error="$kit['error']" :required="$kit['required']" :hide-label="$kit['hideLabel']">
    <input type="hidden" name="{{ $name }}"/>
    <div class="pnl-selectwrap pnl-selectwrap--picker">
        <select class="pnl-select {{ $class }}" id="{{ $id }}" name="{{ $name }}" {!! $attributes !!}>
            @if ($groups)
                @foreach ($groups as $group)
                    <optgroup label="{{ $group['label'] }}">
                        @foreach ($group['options'] as $select => $option)
                            <option value="{{ $select }}" @selected($select == old($column, $value))>{{ $option }}</option>
                        @endforeach
                    </optgroup>
                @endforeach
            @else
                <option value=""></option>
                @foreach ($options as $select => $option)
                    <option value="{{ $select }}" @selected($select == old($column, $value)) @isset($optionImages[$select]) data-image="{{ $optionImages[$select] }}" @endisset>{{ $option }}</option>
                @endforeach
            @endif
        </select>
    </div>
</x-panel.field>

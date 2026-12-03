{{-- Every upload field of a laravel-admin form (file, image, multiple; form engine, App\Admin\Fields\RendersUploadOnTheKit): the kit file-field. --}}
@php $kit = \App\Admin\Form\KitField::props(get_defined_vars(), $errors ?? null); @endphp
<x-panel.file-field
    :name="$name" :id="$id" :label="$kit['label']" :hint="$kit['hint']" :error="$kit['error']" :required="$kit['required']"
    :compact="! isset($kitFiles)" :image="$kitImage ?? false" :multiple="$kitMultiple ?? false" :accept="$kitAccept ?? null" :files="$kitFiles ?? []"
    :class="($kitMultiple ?? false) ? 'span-2' : null" />

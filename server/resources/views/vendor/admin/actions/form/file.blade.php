{{-- The picture field of an action's modal form ($this->image(...) of a row / batch action): the kit file-field, not the browser's file input.
     (Encore's Interactor sets this view for image() only; file() already draws admin::form.file, the kit.) --}}
@php $kit = \App\Admin\Form\KitField::props(get_defined_vars(), $errors ?? null); @endphp
<x-panel.file-field :name="$name" :id="$id" :label="$kit['label']" :hint="$kit['hint']" :error="$kit['error']" :required="$kit['required']" :image="true" :compact="true" />

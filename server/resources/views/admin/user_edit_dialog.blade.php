{{-- The edit dialog on a user's page (admin/users/{id}): the SAME form as admin/users/{id}/edit (UserController::form, the fields the features add
     through the users.form_field slot) drawn inside the kit modal, saved by the same update() - one definition, so the two cannot drift apart.
     "Cancel" closes it; after saving the admin is back on the user's page. --}}
<x-panel.modal id="user-edit" :title="__('Edit User')" size="lg">
    {!! str_replace('<form ', '<form id="user_edit_form" ', $form->open()) !!}
        <x-panel.error-summary :items="\App\Admin\Form\KitField::summary($errors ?? null)" />
        <div class="fields-group pnl-fgrid">
            @foreach ($layout->columns() as $column)
                @foreach ($column->fields() as $field)
                    {!! $field->render() !!}
                @endforeach
            @endforeach
        </div>
        @foreach ($form->getHiddenFields() as $field)
            {!! $field->render() !!}
        @endforeach
        <input type="hidden" name="_previous_" value="{{ url()->current() }}">
    {!! $form->close() !!}
    <x-slot:foot>
        <x-panel.button data-modal-close>{{ __('Cancel') }}</x-panel.button>
        <x-panel.button variant="primary" type="submit" form="user_edit_form" icon="fa fa-save">{{ __('Save') }}</x-panel.button>
    </x-slot:foot>
</x-panel.modal>

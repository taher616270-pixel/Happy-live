{{-- The footer of a laravel-admin form (form engine): the kit save bar. Cancel goes back to the list the form belongs to; the "continue editing" and
     "continue creating" checkboxes are the save button's menu (after-save 1 | 2). A form whose submit was disabled has no bar. --}}
@csrf
@if (in_array('submit', $buttons))
    <x-panel.save-bar
        :cancel="preg_replace('#/(create|[^/]+/edit)$#', '', request()->url())"
        :more="array_values(array_filter(['edit' => in_array('continue_editing', $checkboxes) ? 'edit' : null, 'new' => in_array('continue_creating', $checkboxes) ? 'new' : null]))" />
@endif

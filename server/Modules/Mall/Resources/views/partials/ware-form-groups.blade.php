{{-- The one product form: the type picked here shows the media fields that kind reads, without loading the page again.
     $groups: type => the field groups it owns; $columns: group => the controls of the group; $kind: the type the form opened on (a tab, or the stored one). --}}
<script>
(function () {
    var groups = @json($groups);
    var columns = @json($columns);
    var opened = @json($kind);

    // a field is its label AND its control: hiding the control alone leaves the label standing on the page
    function rowOf(control) {
        return control.closest('.pnl-field') || control.closest('.form-group') || control.parentNode;
    }

    function toggle(rows, on) {
        rows.forEach(function (row) {
            row.style.display = on ? '' : 'none';
            Array.prototype.forEach.call(row.querySelectorAll('input, select, textarea'), function (control) { control.disabled = !on; });
        });
    }

    function rowsOfGroup(group) {
        var rows = [];
        (columns[group] || []).forEach(function (name) {
            Array.prototype.forEach.call(document.querySelectorAll('[name="' + name + '"], [name^="' + name + '["]'), function (control) {
                var row = rowOf(control);
                if (rows.indexOf(row) === -1) { rows.push(row); }
            });
        });
        return rows;
    }

    // every field sits at the top of its cell, glued to its label (the grid would stretch a short field to the height of the tall one beside it)
    function stickToTop() {
        var type = document.getElementById('type');
        var form = type ? type.closest('form') : null;
        if (!form) { return; }
        Array.prototype.forEach.call(form.querySelectorAll('.pnl-field'), function (field) { field.style.alignSelf = 'start'; });
    }

    function show(type) {
        var own = groups[String(type)] || [];
        Object.keys(columns).forEach(function (group) {
            if (group === 'key' || group === 'key_json') { return; }
            toggle(rowsOfGroup(group), own.indexOf(group) !== -1);
        });
        toggle(Array.prototype.slice.call(document.querySelectorAll('details.dev-settings')), own.indexOf('key') !== -1 || own.indexOf('key_json') !== -1);
        stickToTop();
    }

    function current() {
        var select = document.getElementById('type');
        return select && select.value ? select.value : opened;
    }

    document.addEventListener('change', function (e) {
        if (e.target && e.target.id === 'type') { show(e.target.value); }
    });
    show(current());
    document.addEventListener('DOMContentLoaded', function () { show(current()); });
})();
</script>

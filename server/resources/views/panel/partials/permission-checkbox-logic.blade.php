{{-- The checkbox logic of the permission tabs (select all per group / category / page, the hidden #permissions_all list); the category
     tabs are the kit's pane tabs (public/js/panel-kit.js). Prints plain JS for the caller's <script>. Reads $selected and, when true,
     $withSelectAll from the caller. --}}
panelReady(function () {
    const selectedPermissions = new Set(@json($selected ?? []));
    const all = (selector, root) => Array.from((root || document).querySelectorAll(selector));
    const attr = (name, value) => '[data-' + name + '="' + CSS.escape(String(value)) + '"]';

    function updateHiddenInput() {
        const hidden = document.getElementById('permissions_all');
        if (hidden) {
            hidden.value = [...selectedPermissions].join(',');
        }
@if($withSelectAll ?? false)
        updateCounter();
        updateGlobalCheckboxState();
@endif
    }

@if($withSelectAll ?? false)
    function updateCounter() {
        const boxes = all('.permission-checkbox');
        const count = document.getElementById('selected-count');
        const total = document.getElementById('total-count');
        if (count) { count.textContent = boxes.filter(box => box.checked).length; }
        if (total) { total.textContent = boxes.length; }
    }

    function updateGlobalCheckboxState() {
        const boxes = all('.permission-checkbox');
        const checked = boxes.filter(box => box.checked).length;
        const global = document.getElementById('global-select-all');
        if (global) {
            global.checked = checked === boxes.length && boxes.length > 0;
            global.indeterminate = false;
        }
    }
@endif

    function setAll(boxes, state) {
        boxes.forEach(function (box) {
            const id = parseInt(box.value);
            if (state && !box.checked) {
                selectedPermissions.add(id);
                box.checked = true;
            } else if (!state && box.checked) {
                selectedPermissions.delete(id);
                box.checked = false;
            }
        });
    }

    function getBrowsePermissionId(box) {
        const container = box.closest('.permission-group');
        const browse = container ? all('.permission-checkbox', container).find(other => (other.dataset.slug || '').includes('browse-')) : null;

        return browse ? parseInt(browse.value) : null;
    }

    function syncSelectAll(selector, boxes) {
        all(selector).forEach(function (target) {
            target.checked = boxes.every(box => box.checked);
            target.indeterminate = false;
        });
    }

    function updateGroupCheckboxState(group, category) {
        syncSelectAll('.group-select-all' + attr('group', group) + attr('category', category), all('.permission-checkbox' + attr('group', group) + attr('category', category)));
    }

    function updateCategoryCheckboxState(category) {
        syncSelectAll('.category-select-all' + attr('category', category), all('.permission-checkbox' + attr('category', category)));
    }

    all('.permission-checkbox').forEach(function (box) {
        box.addEventListener('change', function () {
            const id = parseInt(box.value);
            const slug = box.dataset.slug;

            if (box.checked) {
                selectedPermissions.add(id);

                if (slug && (slug.includes('create-') || slug.includes('edit-') || slug.includes('delete-'))) {
                    const browseId = getBrowsePermissionId(box);
                    if (browseId) {
                        selectedPermissions.add(browseId);
                        const browseBox = document.getElementById('perm-' + browseId);
                        if (browseBox) { browseBox.checked = true; }
                    }
                }
            } else {
                selectedPermissions.delete(id);

                if (slug && slug.includes('browse-')) {
                    const container = box.closest('.permission-group');
                    all('.permission-checkbox', container || document).forEach(function (related) {
                        const relatedSlug = related.dataset.slug;
                        if (relatedSlug && (relatedSlug.includes('create-') || relatedSlug.includes('edit-') || relatedSlug.includes('delete-'))) {
                            selectedPermissions.delete(parseInt(related.value));
                            related.checked = false;
                        }
                    });
                }
            }

            updateGroupCheckboxState(box.dataset.group, box.dataset.category);
            updateCategoryCheckboxState(box.dataset.category);
            updateHiddenInput();
        });
    });

    all('.group-select-all').forEach(function (selectAll) {
        selectAll.addEventListener('change', function () {
            setAll(all('.permission-checkbox' + attr('group', selectAll.dataset.group) + attr('category', selectAll.dataset.category)), selectAll.checked);
            updateCategoryCheckboxState(selectAll.dataset.category);
            updateHiddenInput();
        });
    });

    all('.category-select-all').forEach(function (selectAll) {
        selectAll.addEventListener('change', function () {
            const category = selectAll.dataset.category;
            setAll(all('.permission-checkbox' + attr('category', category)), selectAll.checked);
            all('.group-select-all' + attr('category', category)).forEach(function (group) {
                group.checked = selectAll.checked;
                group.indeterminate = false;
            });
            updateHiddenInput();
        });
    });

@if($withSelectAll ?? false)
    const globalSelectAll = document.getElementById('global-select-all');
    if (globalSelectAll) {
        globalSelectAll.addEventListener('change', function () {
            setAll(all('.permission-checkbox'), globalSelectAll.checked);
            all('.group-select-all, .category-select-all').forEach(function (box) {
                box.checked = globalSelectAll.checked;
                box.indeterminate = false;
            });
            updateHiddenInput();
        });
    }
@endif

    all('.group-select-all').forEach(box => updateGroupCheckboxState(box.dataset.group, box.dataset.category));
    all('.category-select-all').forEach(box => updateCategoryCheckboxState(box.dataset.category));
    updateHiddenInput();
});

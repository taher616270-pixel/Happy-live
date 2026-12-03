<script>
(function () {
    var classSelect = document.querySelector('select[name="room_class"]');
    var typeSelect = document.querySelector('select[name="room_type"]');
    if (!classSelect || !typeSelect) { return; }
    var holder = typeSelect.closest('.form-group');

    function ready() {
        typeSelect.disabled = false;
        if (holder) { holder.style.opacity = '1'; }
    }

    classSelect.addEventListener('change', function () {
        typeSelect.disabled = true;
        if (holder) { holder.style.opacity = '0.5'; }
        typeSelect.innerHTML = '<option value="" data-loading="1">' + @json(__('Loading...')) + '</option>';
        typeSelect.dispatchEvent(new Event('change', { bubbles: true }));
    });

    // the sub-categories are loaded into the select by the form: its options changing means the answer came
    new MutationObserver(function () {
        if (typeSelect.disabled && !typeSelect.querySelector('option[data-loading]')) { ready(); }
    }).observe(typeSelect, { childList: true });
})();
</script>

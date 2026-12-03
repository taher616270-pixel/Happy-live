@php
$vipLevel = $model->vip_level ?? '';

$labelVIP = __('VIP Level');
$placeholderVIP = __('Less than 256');
@endphp

<div id="extra_fields_container"></div> {{-- dynamic fields container --}}





<script>
(function () {
    const categories = @json($categories); // id + type of every category
    const container = document.getElementById('extra_fields_container');
    if (!container) { return; }

    const labels = {
        vip: @json($labelVIP),
        vipPlaceholder: @json($placeholderVIP),
        luckyNote: @json(__('The economy of the lucky gifts is set once for all of them, in the lucky gift settings: a gift has no percentages of its own.'))
    };

    function escapeAttr(value) {
        return String(value).replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;');
    }

    function renderLuckyGift() {
        container.insertAdjacentHTML('beforeend', `
<div class="pnl-alert pnl-mt-xs" role="status">
    <i class="fa fa-info-circle" aria-hidden="true"></i> ${escapeAttr(labels.luckyNote)}
</div>`);
    }

    function renderVIP(level) {
        container.innerHTML = `
<div class="pnl-field">
    <div class="pnl-field__head"><label class="pnl-label" for="gift_vip_level">${escapeAttr(labels.vip)}</label></div>
    <input type="number" id="gift_vip_level" name="vip_level" class="pnl-input"
           placeholder="${escapeAttr(labels.vipPlaceholder)}"
           value="${escapeAttr(level)}">
</div>`;
    }

    // the fields follow the category picked in the form
    function apply(id) {
        container.innerHTML = '';
        renderVIP(@json($vipLevel));
        const category = categories.find(function (c) { return String(c.id) === String(id); });
        if (!category) { return; }
        if (category.type === 'lucky_gift') {
            renderLuckyGift();
        }
    }

    // the category list is a select2: its picker does not raise a native event, so the page reads the value on a native change and, for the picker, every 300ms
    const picker = document.querySelector('[name="gift_category_id"]');
    if (picker) {
        let last = null;
        const sync = function () {
            if (picker.value !== last) { last = picker.value; apply(last); }
        };
        picker.addEventListener('change', sync);
        window.setInterval(sync, 300);
        sync();
    }
})();
</script>

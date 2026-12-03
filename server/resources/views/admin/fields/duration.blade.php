<div class="{{$viewClass['form-group']}} {!! !$errors->has($errorKey) ? '' : 'has-error' !!} duration-field">

    <label for="{{$id}}" class="{{$viewClass['label']}} control-label">{{$label}}</label>

    <div class="{{$viewClass['field']}}">

        @include('admin::form.error')

        <div class="input-group duration-field__box">
            {{-- the column that is posted: always whole days --}}
            <input type="hidden" name="{{$name}}" value="{{ old($column, $value) }}" class="duration-days" id="{{$id}}" />
            <input type="number" min="1" step="1" class="pnl-input duration-count" value="{{ old($column, $value) }}" required placeholder="&#8294;1 - {{ $maxDays }}&#8297;" />
            <span class="input-group-btn">
                <select class="pnl-select duration-unit">
                    @foreach($units as $unit)
                        <option value="{{ $unit }}" @if($unit === 'days') selected @endif>{{ __($unit) }}</option>
                    @endforeach
                </select>
            </span>
        </div>

        @include('admin::form.help-block')

    </div>
</div>
<script>
(function () {
    var factor = {days: 1, months: 30, years: 365};
    function sync(box) {
        var count = parseInt(box.querySelector('.duration-count').value, 10);
        var unit = box.querySelector('.duration-unit').value;
        box.querySelector('.duration-days').value = isNaN(count) ? '' : count * (factor[unit] || 1);
    }
    // the container is reloaded (pjax): the listeners are on the document, bound once, never stacked
    if (!window.__durationField) {
        window.__durationField = true;
        var onEdit = function (e) {
            var part = e.target.closest ? e.target.closest('.duration-field .duration-count, .duration-field .duration-unit') : null;
            if (part) { sync(part.closest('.duration-field')); }
        };
        document.addEventListener('input', onEdit);
        document.addEventListener('change', onEdit);
    }
})();
</script>

{{-- The order and the switches of the store's types (kit): a table card with up/down buttons, closed by its save bar. $rows, $canEdit. --}}
<form method="POST" action="{{ admin_url('store-types/save') }}" id="store-types-form">
    @csrf
    <x-panel.table :title="__('Store Types')" icon="fa fa-sort">
        <p class="pnl-hint">{{ __('store_types_help') }}</p>
        <table class="pnl-table" id="store-types-table">
            <thead>
                <tr>
                    <th>{{ __('Order') }}</th>
                    <th>{{ __('type') }}</th>
                    <th>{{ __('Status') }}</th>
                    @if ($canEdit)<th></th>@endif
                </tr>
            </thead>
            <tbody>
                @foreach ($rows as $row)
                    <tr data-type="{{ $row['type'] }}">
                        <td data-label="{{ __('Order') }}" class="store-type-pos">{{ $row['order'] }}</td>
                        <td data-label="{{ __('type') }}">
                            {{ $row['name'] }}
                            <input type="hidden" name="order[]" value="{{ $row['type'] }}">
                        </td>
                        <td data-label="{{ __('Status') }}">
                            <x-panel.switch-input name="enabled[]" :value="$row['type']" :checked="$row['enabled']" :disabled="! $canEdit" />
                        </td>
                        @if ($canEdit)
                            <td>
                                <x-panel.button size="icon" icon="fa fa-arrow-up" class="store-type-up" title="{{ __('store_types_up') }}">{{ __('store_types_up') }}</x-panel.button>
                                <x-panel.button size="icon" icon="fa fa-arrow-down" class="store-type-down" title="{{ __('store_types_down') }}">{{ __('store_types_down') }}</x-panel.button>
                            </td>
                        @endif
                    </tr>
                @endforeach
            </tbody>
        </table>
    </x-panel.table>
    @if ($canEdit)
        <x-panel.save-bar :more="false" />
    @endif
</form>

<script>
    (function () {
        var body = document.querySelector('#store-types-table tbody');
        if (!body) { return; }
        function renumber() {
            Array.prototype.forEach.call(body.children, function (tr, i) {
                tr.querySelector('.store-type-pos').textContent = i + 1;
            });
        }
        body.addEventListener('click', function (e) {
            var up = e.target.closest('.store-type-up');
            var down = e.target.closest('.store-type-down');
            var tr = e.target.closest('tr');
            if (!tr || (!up && !down)) { return; }
            if (up && tr.previousElementSibling) { body.insertBefore(tr, tr.previousElementSibling); }
            if (down && tr.nextElementSibling) { body.insertBefore(tr.nextElementSibling, tr); }
            renumber();
        });
    })();
</script>

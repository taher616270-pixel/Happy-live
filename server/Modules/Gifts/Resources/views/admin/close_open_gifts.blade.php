<div>

    <x-panel.switch-item id="stopChargeCheckbox" :label="__('Stop everyone from sending gifts')" :checked="$stop_gifts == 1" />

    <script>
        @include('gifts::partials.switch-post', ['switchId' => 'stopChargeCheckbox', 'switchUrl' => '/admin/close-open-gift', 'switchKey' => 'stop_gifts'])
    </script>
</div>

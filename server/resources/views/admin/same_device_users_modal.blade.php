{{-- $urlTemplate (optional): where the list of the other accounts comes from, "{id}" being the user; with it public/js/panel-kit.js opens and pages the window --}}
<x-panel.modal id="sameDeviceUsersModal" size="lg" :title="__('Other Accounts On The Same Device')" :data-url-template="$urlTemplate ?? null">
    <div class="ug-loader">
        <i class="fa fa-spinner fa-spin fa-2x"></i>
        <p>{{ __('Loading') }}...</p>
    </div>
</x-panel.modal>

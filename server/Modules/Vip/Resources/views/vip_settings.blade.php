{{-- VIP settings (kit): the switches saved by POST admin/ovip-config. $config: the saved values. --}}
<form action="{{ route('admin.ovip-config') }}" method="POST" enctype="multipart/form-data">
    @csrf
    <x-panel.form-section :title="__('vip Settings')" icon="fa fa-crown">
        <x-panel.field :label="__('Enable Vip Auto')" for="enable_vip_auto" :hint="__('Using Vip without presenting')">
            <div class="pnl-selectwrap">
                <select name="enable_vip_auto" id="enable_vip_auto" class="pnl-select">
                    <option value="1" @selected(isset($config['enable_vip_auto']) && $config['enable_vip_auto'])>{{ __('True') }}</option>
                    <option value="0" @selected(isset($config['enable_vip_auto']) && ! $config['enable_vip_auto'])>{{ __('False') }}</option>
                </select>
            </div>
        </x-panel.field>
    </x-panel.form-section>
    <x-panel.save-bar attached :more="false" />
</form>

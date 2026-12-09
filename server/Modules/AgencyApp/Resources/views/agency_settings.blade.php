@php
    // the agency's own settings (owner 11-16): every target setting - the system, the amounts, the period, the conversion rate, the achieved
    // day, the weights and the excess diamonds - is on the target page (agency-target-settings)
    $sections = [];
    if ($submissionForms) {
        $sections['submission_forms'] = __('Submission Forms');
    }
    $sections['host_leave_agency'] = __('allow_host_leave_agency');
    $sections['host_diamond'] = __('host_diamond_image');
    $openSection = array_key_exists((string) $tab, $sections) ? $tab : array_key_first($sections);
    $updateUrl = route('admin.app.settings.update');
@endphp
<div class="pnl-settings">
    <x-panel.tabs :label="__('Settings')">
        @foreach ($sections as $key => $label)
            <x-panel.tab :pane="$key" :active="$openSection === $key">{{ $label }}</x-panel.tab>
        @endforeach
    </x-panel.tabs>

    @if ($submissionForms)
        <div id="submission_forms" role="tabpanel" {{ ($openSection !== 'submission_forms') ? 'hidden' : '' }}>
            @php $canDesign = \Encore\Admin\Facades\Admin::user()->can('edit-templates-form') || \Encore\Admin\Facades\Admin::user()->can('*'); @endphp
            <x-panel.card :title="__('Submission Forms')" :subtitle="__('submission_forms_help')" icon="fa fa-file-text-o">
                @foreach ($submissionForms as $form)
                    <div class="pnl-row-c pnl-row-c--6" data-form-template="{{ $form['template']->id }}">
                        <x-panel.switch-item :id="'submission-form-' . $form['type']" :label="$form['label']" :checked="(bool) $form['template']->is_active" :disabled="! $canDesign" class="submission-form-toggle" />
                        @if ($canDesign)
                            <x-panel.button size="sm" variant="ghost" icon="fa fa-pencil" :href="admin_url('form-templates/' . $form['template']->id . '/edit') . '?return=' . urlencode(request()->fullUrl())">{{ __('Design Form') }}</x-panel.button>
                        @endif
                    </div>
                @endforeach
            </x-panel.card>
        </div>
    @endif

    <div id="host_leave_agency" role="tabpanel" {{ ($openSection !== 'host_leave_agency') ? 'hidden' : '' }}>
        <form method="POST" action="{{ $updateUrl }}" class="pnl-form">
            @csrf
            {{-- owner 11-16: who takes a host out of his agency, whenever (no day window); the platform admin always may, from the panel.
                 Every way out is a transfer: the agency keeps what it was paid, the host takes his progress to the agency he joins next. --}}
            <x-panel.form-section :title="__('allow_host_leave_agency')" :description="__('host_leave_mode_help')" icon="fa fa-sign-out" columns="1">
                <div class="pnl-choices pnl-choices--cards" role="radiogroup">
                    @foreach (\Modules\AgencyApp\Support\AgencyLeaveSettings::MODES as $mode)
                        <x-panel.option-card name="host_leave_mode" :value="$mode" :title="__('host_leave_mode_' . $mode)" :description="__('host_leave_mode_' . $mode . '_help')" :checked="$leaveMode === $mode" />
                    @endforeach
                </div>
            </x-panel.form-section>
            <x-panel.save-bar :more="false" attached />
        </form>
    </div>

    <div id="host_diamond" role="tabpanel" {{ ($openSection !== 'host_diamond') ? 'hidden' : '' }}>
        {{-- the picture of a host's diamond: the panel's agency screens draw it wherever a host's diamonds show (the stock gem until one is uploaded) --}}
        @php $hostDiamondImage = \App\Admin\Support\DiamondIcon::url(\Modules\AgencyApp\Support\HostDiamondImage::KIND); @endphp
        <form method="POST" action="{{ $updateUrl }}" enctype="multipart/form-data" class="pnl-form">
            @csrf
            <x-panel.form-section :title="__('host_diamond_image')" :description="__('host_diamond_image_help')" columns="1">
                <x-panel.file-field :name="\Modules\AgencyApp\Support\HostDiamondImage::KEY" id="host_diamond_image" :label="__('host_diamond_image')" image :files="$hostDiamondImage === null ? [] : [$hostDiamondImage]" />
            </x-panel.form-section>
            <x-panel.save-bar :more="false" attached />
        </form>
    </div>
</div>

<script>
    panelReady(function () {
        if (!window.agencyFormTemplateToggleBound) {
            window.agencyFormTemplateToggleBound = true;
            document.addEventListener('change', function (event) {
                var input = event.target.closest('[data-form-template] input[type="checkbox"]');
                if (!input) return;
                var template = input.closest('[data-form-template]').getAttribute('data-form-template');
                var token = document.querySelector('meta[name="csrf-token"]');
                fetch(window.agencyFormTemplateBase + '/' + encodeURIComponent(template) + '/toggle-active', {
                    method: 'POST',
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': token ? token.getAttribute('content') : '' },
                    credentials: 'same-origin'
                }).then(function (res) {
                    if (!res.ok) throw new Error(res.status);
                    return res.json();
                }).then(function (res) {
                    input.checked = !!res.is_active;
                    window.adminToast({ type: 'success', message: window.agencyFormTemplateText.saved });
                }).catch(function () {
                    input.checked = !input.checked;
                    window.adminToast({ type: 'error', message: window.agencyFormTemplateText.error });
                });
            });
        }
        window.agencyFormTemplateBase = @json(admin_url('form-templates'));
        window.agencyFormTemplateText = { saved: @json(__('Saved successfully')), error: @json(__('Error')) };
    });
</script>

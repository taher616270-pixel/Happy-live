{{-- Import a translated sheet (kit): language, text set and the file in the kit file field (its limits under it), Preview / Apply in the form's
     actions, and the report of the last run as kit label/value pairs. --}}
@php($scopeLabels = ['all' => __('translations_screen.all_texts'), 'app' => __('translations_screen.app'), 'panel' => __('translations_screen.panel'), 'content' => __('translations_screen.content')])
@include('admin.translations.partials.status')
<form method="POST" action="{{ admin_url('translations/import') }}" enctype="multipart/form-data">
    @csrf
    {{-- no language / text-set pickers: the sheet goes into the tab and language the person came from (they are fixed, shown, and sent along) --}}
    <input type="hidden" name="language" value="{{ $language }}">
    <input type="hidden" name="scope" value="{{ $scope }}">
    <x-panel.form-section :title="__('translations_screen.import')" icon="fa fa-upload">
        <x-panel.detail-list columns="2" :items="[[__('translations_screen.language'), $languageName . ' (' . $language . ')', 'text'], [__('translations_screen.title'), $scopeLabels[$scope], 'text']]" />
        <x-panel.file-field name="sheet" :label="__('translations_screen.file')" accept=".xlsx,.csv" :hint="__('translations_screen.file')" class="span-2" required />
        <x-slot:foot>
            <div class="pnl-actions">
                <button name="mode" value="preview" class="pnl-btn pnl-btn--secondary">{{ __('translations_screen.preview') }}</button>
                <button name="mode" value="apply" class="pnl-btn pnl-btn--primary">{{ __('translations_screen.apply') }}</button>
            </div>
        </x-slot:foot>
    </x-panel.form-section>
</form>
@if ($report)
    <x-panel.card :title="__('translations_screen.preview')">
        <x-panel.detail-list columns="2" :items="collect(['rows', 'applied', 'unchanged', 'empty', 'unknown_ref', 'out_of_scope', 'rejected'])->map(fn ($k) => [__('translations_screen.report_' . $k), $report[$k], 'number'])->all()" />
        @if ($report['samples'])
            <ul class="pnl-plainlist">
                @foreach ($report['samples'] as $sample)
                    <li><bdi dir="ltr">#{{ $sample['row'] }}</bdi>: {{ $sample['why'] }}</li>
                @endforeach
            </ul>
        @endif
    </x-panel.card>
@endif

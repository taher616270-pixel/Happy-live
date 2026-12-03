{{-- Languages and translation (kit): the three text sets as tabs, the kit toolbar (language, filter, group, search, and the
     export / import actions), the rows in the kit table - each row saves on its own without leaving the page ([data-inline-save]) - and the
     kit pager under them, so the list is a page at a time on a phone too. --}}
@php
    $scopeLabels = ['app' => __('translations_screen.app'), 'panel' => __('translations_screen.panel'), 'content' => __('translations_screen.content')];
    $filterLabels = ['all' => __('translations_screen.all'), 'missing' => __('translations_screen.missing'), 'stale' => __('translations_screen.stale'), 'unclassified' => __('translations_screen.unclassified')];
    $url = fn (array $over = []) => admin_url('translations') . '?' . http_build_query(array_merge(['language' => $language, 'scope' => $scope, 'filter' => $filter, 'q' => $q, 'group' => $group], $over));
@endphp
@include('admin.translations.partials.status')
<x-panel.tabs :label="__('translations_screen.title')">
    @foreach ($scopeLabels as $tab => $tabLabel)
        <x-panel.tab :href="$url(['scope' => $tab, 'filter' => 'all', 'group' => '', 'page' => null])" :active="$scope === $tab">{{ $tabLabel }}</x-panel.tab>
    @endforeach
</x-panel.tabs>
<x-panel.data-table :rows="$rows" :per-page="\App\Admin\Controllers\TranslationController::PAGE_SIZES" :empty-title="__('translations_screen.no_rows')" empty-icon="fa fa-language">
    <x-slot:toolbar>
        <form method="GET" action="{{ admin_url('translations') }}" class="pnl-toolbar__form">
            <input type="hidden" name="scope" value="{{ $scope }}">
            <div class="pnl-search"><i class="fa fa-search" aria-hidden="true"></i><input type="search" name="q" value="{{ $q }}" class="pnl-input" placeholder="{{ __('translations_screen.search') }}" aria-label="{{ __('translations_screen.search') }}"></div>
            <div class="pnl-selectwrap"><select name="language" class="pnl-select" aria-label="{{ __('translations_screen.language') }}" data-autosubmit>
                @foreach ($languages as $l)
                    <option value="{{ $l->code }}" @selected($l->code === $language)>{{ $l->native_name ?: $l->name }} ({{ $l->code }})</option>
                @endforeach
            </select></div>
            <div class="pnl-selectwrap"><select name="filter" class="pnl-select" aria-label="{{ __('Filters') }}" data-autosubmit>
                @foreach ($filters as $f)
                    <option value="{{ $f }}" @selected($f === $filter)>{{ $filterLabels[$f] }}</option>
                @endforeach
            </select></div>
            @if ($scope === 'content' && $groups !== [])
                <div class="pnl-selectwrap"><select name="group" class="pnl-select" aria-label="{{ __('translations_screen.all_groups') }}" data-autosubmit>
                    <option value="">{{ __('translations_screen.all_groups') }}</option>
                    @foreach ($groups as $g)
                        <option value="{{ $g }}" @selected($g === $group)>{{ __($g) }}</option>
                    @endforeach
                </select></div>
            @endif
            <button class="pnl-btn pnl-btn--secondary">{{ __('translations_screen.show') }}</button>
        </form>
        <div class="pnl-toolbar__end">
            @if ($can['export'])
                <x-panel.menu :label="__('translations_screen.export')">
                    <x-slot:trigger><button type="button" class="pnl-btn pnl-btn--secondary" aria-haspopup="menu" aria-expanded="false"><i class="fa fa-download" aria-hidden="true"></i><span>{{ __('translations_screen.export') }}</span></button></x-slot:trigger>
                    {{-- a real file download of the current tab and filter: outside pjax (target _blank is not taken over by it), the server answers with an attachment --}}
                    @foreach (['xlsx', 'csv'] as $format)
                        <a href="{{ admin_url('translations/export') . '?' . http_build_query(['language' => $language, 'scope' => $scope, 'filter' => $filter, 'q' => $q, 'group' => $group, 'format' => $format]) }}" target="_blank" rel="noopener" download>{{ $format }}</a>
                    @endforeach
                </x-panel.menu>
            @endif
            @if ($can['import'])
                <a class="pnl-btn pnl-btn--secondary" href="{{ admin_url('translations/import') . '?' . http_build_query(['language' => $language, 'scope' => $scope]) }}"><i class="fa fa-upload" aria-hidden="true"></i><span>{{ __('translations_screen.import') }}</span></a>
            @endif
        </div>
    </x-slot:toolbar>
    @if ($rows->count())
        <table class="pnl-table">
            <thead><tr><th scope="col" class="pnl-trcol-source">{{ __('translations_screen.source') }}</th><th scope="col">{{ __('translations_screen.translation') }}</th></tr></thead>
            <tbody>
                @foreach ($rows as $row)
                    <tr>
                        <td data-label="{{ __('translations_screen.source') }}"><bdi dir="ltr">{{ $row->source_text ?? $row->key_text }}</bdi>@if ($scope === 'content' && $row->context)<span class="pnl-hint pnl-block">{{ __($row->context) }}</span>@endif</td>
                        <td class="is-block" data-label="{{ __('translations_screen.translation') }}">
                            @if ($language === $sourceLanguage)
                                {{-- the source language is the text itself: it is shown as it is, never as an empty box waiting for a translation --}}
                                <bdi dir="ltr">{{ $row->source_text ?? $row->key_text }}</bdi> <span class="pnl-hint">{{ __('translations_screen.is_source') }}</span>
                            @elseif ($can['edit'])
                                <form method="POST" action="{{ admin_url('translations/value') }}" class="pnl-inlinesave" data-inline-save>
                                    @csrf
                                    <input type="hidden" name="key_id" value="{{ $row->key_id }}">
                                    <input type="hidden" name="language" value="{{ $language }}">
                                    <input type="hidden" name="scope" value="{{ $scope }}">
                                    @php $source = (string) ($row->source_text ?? $row->key_text); @endphp
                                    @if (mb_strlen($source) <= 60 && ! str_contains($source, "\n") && ! str_contains((string) $row->text, "\n"))
                                        {{-- a short text is one line (no 90px box for a two-word label) --}}
                                        <input type="text" name="text" class="pnl-input" value="{{ $row->text }}" aria-label="{{ __('translations_screen.translation') }}">
                                    @else
                                        <textarea name="text" class="pnl-textarea pnl-textarea--fit" rows="{{ min(6, max(2, (int) ceil(mb_strlen($source) / 60))) }}" aria-label="{{ __('translations_screen.translation') }}">{{ $row->text }}</textarea>
                                    @endif
                                    <div class="pnl-actions">
                                        <button class="pnl-btn pnl-btn--secondary pnl-btn--sm">{{ __('translations_screen.save') }}</button>
                                        <span class="pnl-inlinesave__status" data-inline-status aria-live="polite"></span>
                                    </div>
                                </form>
                            @else
                                {{ $row->text }}
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</x-panel.data-table>

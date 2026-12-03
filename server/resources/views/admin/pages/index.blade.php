{{-- The Pages screen (admin/pages): one screen under Settings. Tab "System" = the five fixed pages
     (about, privacy, terms, child-safety, delete-account: fixed names, no delete or rename), then one tab per entry a feature
     registered in PanelSlots 'pages.tab' (label = translation key, icon, view, view_data?, order?, visible?) and opened with
     ?tab=<key>. The row's editor is one textarea (the default language's text, HTML or plain text; the other languages come from the translation screen) and
     a "copy link" button for the public URL (the kit's [data-copy]). $pages: the system rows (Page models, by name), $catalog: App\Contracts\PageCatalog. --}}
@php
    $editing = (string) request('name', '');
    $labels = [
        'about' => __('About Us'), 'privacy' => __('Privacy Policy'), 'terms' => __('Terms of Service'),
        'child-safety' => __('Child Safety Standards'), 'delete-account' => __('Delete Account'),
    ];
@endphp
<x-panel.tab-page place="pages.tab" :label="__('Pages')" :base="['system' => ['label' => __('System pages'), 'icon' => 'fa fa-lock']]">
    <x-panel.table :title="__('Fixed pages')" :description="__('Fixed pages of the app: edit the text, the names never change')" mobile="stack">
        <table class="pnl-table">
            <thead><tr><th>{{ __('Page title') }}</th><th>{{ __('Public link') }}</th><th>{{ __('Updated') }}</th><th class="w-act"></th></tr></thead>
            <tbody>
            @foreach ($catalog->systemNames() as $name)
                @php $page = $pages[$name] ?? null; $url = $catalog->publicUrl($name); @endphp
                <tr>
                    <td class="cell-user"><strong>{{ $labels[$name] ?? $name }}</strong> <span class="pnl-badge pnl-ltr">{{ $name }}</span></td>
                    <td data-label="{{ __('Public link') }}"><a href="{{ $url }}" target="_blank" rel="noopener" class="pnl-ltr">{{ $url }}</a></td>
                    <td data-label="{{ __('Updated') }}"><span class="pnl-ltr">{{ $page?->updated_at?->format('Y-m-d H:i') ?? '—' }}</span></td>
                    <td class="w-act">
                        <x-panel.menu>
                            @if ($canEdit)<a href="{{ admin_url('pages?name=' . $name) }}#editor"><i class="fa fa-pencil"></i>{{ __('Edit') }}</a>@endif
                            <button type="button" data-copy="{{ $url }}"><i class="fa fa-link"></i>{{ __('Copy link') }}</button>
                            <a href="{{ $url }}" target="_blank" rel="noopener"><i class="fa fa-external-link"></i>{{ __('Open') }}</a>
                        </x-panel.menu>
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </x-panel.table>

    @if ($canEdit && $editing !== '' && $catalog->isSystem($editing))
        @php $page = $pages[$editing] ?? null; @endphp
        <form id="editor" method="POST" action="{{ admin_url('pages/' . ($page?->id ?? 0)) }}" class="pnl-form">
            @csrf
            @method('PUT')
            <x-panel.form-section :title="($labels[$editing] ?? $editing)" :description="__('HTML or plain text; what you write here is what /page shows')" icon="fa fa-file-text-o">
                {{-- ONE text, in the default language; the other languages are translated on the translations page --}}
                <x-panel.field :label="__('Page content')" for="page-content" span :hint="__('Written once, in the default language. The other languages are translated on the translations page.')" :error="$errors->first('content')" required>
                    <textarea id="page-content" name="content" class="pnl-textarea" rows="16" dir="auto">{{ old('content', $page ? \App\Support\LegalDocuments::defaultText($page) : '') }}</textarea>
                </x-panel.field>
            </x-panel.form-section>
            <x-panel.save-bar :cancel="admin_url('pages')" :more="false" :message="$catalog->publicUrl($editing)">
            </x-panel.save-bar>
        </form>
    @endif
</x-panel.tab-page>

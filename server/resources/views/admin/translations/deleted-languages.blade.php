{{-- The deleted languages under the languages list (kit table), each with Restore. Nothing deleted = nothing drawn. --}}
@if ($deleted->isNotEmpty())
    <x-panel.data-table :title="__('translations_screen.deleted_languages')" density="compact"
        :columns="['code' => __('Code'), 'name' => __('Name'), 'deleted_at' => __('Deleted at'), 'actions' => ['label' => '', 'class' => 'w-act']]"
        :rows="$deleted->map(fn ($language) => [
            'code' => $language->code, 'name' => $language->name, 'deleted_at' => $language->deleted_at,
            'actions' => new \Illuminate\Support\HtmlString(view('admin.translations.partials.restore', ['language' => $language])->render()),
        ])->all()" />
@endif

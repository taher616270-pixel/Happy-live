{{-- The word filter's lists: one tab per language (each list on its own), with how many words it holds, and the add button of the open tab. --}}
<x-panel.toolbar>
    <x-panel.tabs :label="__('word_filter::admin.languages')" wrap>
        @foreach ($languages as $code => $name)
            <x-panel.tab :href="admin_url('sensitive-words') . '?lang=' . urlencode($code)" :active="$code === $current" :badge="(int) ($counts[$code] ?? 0)">{{ $name }}</x-panel.tab>
        @endforeach
    </x-panel.tabs>
    <x-slot:end>
        <x-panel.button icon="fa fa-eye" id="wf-reveal" data-show="{{ __('word_filter::admin.show_words') }}" data-hide="{{ __('word_filter::admin.hide_words') }}"
            onclick="var on=this.dataset.on!=='1';this.dataset.on=on?'1':'0';document.querySelectorAll('.wf-term').forEach(function(e){e.textContent=on?e.dataset.full:e.dataset.masked});this.querySelector('span').textContent=on?this.dataset.hide:this.dataset.show">{{ __('word_filter::admin.show_words') }}</x-panel.button>
    @if (\Encore\Admin\Facades\Admin::user()?->can('create-sensitive-word'))
        <x-panel.button variant="primary" icon="fa fa-plus" :href="admin_url('sensitive-words/create') . '?lang=' . urlencode($current)">{{ __('word_filter::admin.add_words') }}</x-panel.button>
    @endif
    </x-slot:end>
</x-panel.toolbar>

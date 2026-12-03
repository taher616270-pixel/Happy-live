<x-panel.empty :title="__('Make a category first')" icon="fa fa-folder-open">
    {{ __('A gift is listed under a category. Make the first category, then come back to add the gift.') }}
    <div class="pnl-mt-xs">
        <x-panel.button variant="primary" icon="fa fa-plus" :href="$url">{{ __('Go to the gift categories') }}</x-panel.button>
    </div>
</x-panel.empty>

{{-- The pictures of one moment (kit): thumbnails that open full size in the kit lightbox. --}}
<x-panel.card>
    <x-slot:actions>
        <x-panel.button :href="url('admin/moments')" icon="fa fa-arrow-left">{{ __('back') }}</x-panel.button>
    </x-slot:actions>
    <div class="pnl-thumbs">
        @foreach ($galleries as $image)
            <x-panel.evidence-thumb :img="$image->image" :size="200" />
        @endforeach
    </div>
</x-panel.card>

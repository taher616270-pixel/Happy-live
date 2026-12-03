<!-- Main Footer -->
<div class="pnl-modals">
    {{-- the full text of a long description (opened by .view-description; the text is put in #modalDescriptionContent) --}}
    <x-panel.modal id="descriptionModal" :title="__('Full Description')">
        <p id="modalDescriptionContent" class="pnl-prewrap"></p>
        <x-slot:foot>
            <x-panel.button variant="secondary" data-modal-close>{{ __('Close') }}</x-panel.button>
        </x-slot:foot>
    </x-panel.modal>
    {{-- one picture, full size (opened by .view-image; the address is put in #modalImageContent) --}}
    <x-panel.modal id="imageModal" variant="image" :title="__('Image')">
        <img id="modalImageContent" src="" alt="">
    </x-panel.modal>
</div>

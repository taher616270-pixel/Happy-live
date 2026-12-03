<div class="am-preview" data-am-preview="{{ $field }}" data-am-endpoint="{{ $endpoint }}" data-am-unavailable="{{ __('Preview not available for this format') }}" data-am-detected="{{ __('Detected format') }}" data-am-kind="{{ $mode }}">
    <div class="am-preview__stage" data-am-stage>
        @if ($url !== '')
            @if ($mode === 'image')
                <img src="{{ $url }}" alt="" loading="lazy">
            @elseif ($mode === 'svga')
                <div class="svga-player am-preview__svga" id="am-preview-{{ $uid }}" data-url="{{ $url }}"></div>
            @elseif ($mode === 'video')
                <video src="{{ $url }}" controls loop muted autoplay playsinline></video>
            @else
                <p class="am-preview__na">{{ __('Preview not available for this format') }}</p>
            @endif
        @endif
    </div>
    <div class="am-preview__type" data-am-type>{{ $label !== '' ? __('Detected format') . ': ' . $label : '' }}</div>
</div>

{{-- The card of a place, an agency or a user in a tab of the gift summary: image, name (escaped here, once), id. $image is the media markup of the image. --}}
<a href="{{ $url }}" class="pnl-plain-link">
    <div class="pnl-row-c">
        {!! $image !!}
        <div class="pnl-col-c">
            <span class="pnl-under">{{ $name }}</span>
            <span class="pnl-small">ID: {{ $id }}</span>
        </div>
    </div>
</a>

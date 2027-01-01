{{-- The page of one VIP level (kit): the level's picture or animation, then its privileges as thumbnails; a click on a privilege opens the gift it gives in
     a dialog (GET admin/gift-ovip). $oVip. --}}
<x-panel.card :title="__('OVip')" icon="fa fa-crown">
    <div class="pnl-thumbs">
        <div id="imageContainer{{ $oVip->id }}" class="ovip-preview"></div>
    </div>
</x-panel.card>

<x-panel.card :title="__('ovip Privileges')" icon="fa fa-star">
    <div class="pnl-thumbs">
        @foreach ($oVip->privilegs as $privilege)
            <div class="pnl-field">
                <button type="button" class="pnl-thumb privilege-img" data-level="{{ $oVip->level }}" data-type="{{ $privilege->type }}" title="{{ $privilege->name }}" aria-label="{{ $privilege->name }}">
                    <img src="{{ getImagePath($privilege->img1) }}" alt="" loading="lazy">
                </button>
                <span class="pnl-hint">{{ $privilege->name }}</span>
            </div>
        @endforeach
    </div>
</x-panel.card>

<x-panel.modal id="giftModal" :title="__('gifts')" size="sm">
    <div id="giftImageContainer" class="ovip-preview"></div>
    <h4 id="giftTitle"></h4>
</x-panel.modal>

<script>
    function getFileExtension(url) {
        try {
            return new URL(url).pathname.split('.').pop().toLowerCase();
        } catch (e) {
            return String(url).split('.').pop().toLowerCase();
        }
    }

    // a level's (or a gift's) picture, video or SVGA animation, drawn into the container
    function showImageAndMaybeInitSVGA(imageUrl, containerId, canvasId, width, height) {
        const container = document.getElementById(containerId);
        if (!container) { return; }

        const extension = getFileExtension(imageUrl);
        container.innerHTML = '';

        if (extension === 'svga') {
            const canvas = document.createElement('canvas');
            canvas.id = canvasId;
            canvas.width = width;
            canvas.height = height;
            container.appendChild(canvas);
            playSvga(imageUrl, container, canvasId, width, height);
        } else if (extension === 'mp4') {
            const video = document.createElement('video');
            video.width = width;
            video.controls = true;
            const source = document.createElement('source');
            source.src = imageUrl;
            source.type = 'video/mp4';
            video.appendChild(source);
            container.appendChild(video);
        } else {
            container.appendChild(pictureOf(imageUrl, width, height));
        }
    }

    function pictureOf(url, width, height) {
        const img = document.createElement('img');
        img.src = url;
        img.alt = '';
        img.width = width;
        img.height = height;
        img.style.objectFit = 'cover';
        img.style.borderRadius = '50%';
        return img;
    }

    function playSvga(imageUrl, container, canvasId, width, height) {
        function start() {
            try {
                const player = new SVGA.Player('#' + canvasId);
                const parser = new SVGA.Parser('#' + canvasId);
                player.loops = 100;
                player.clearsAfterStop = false;
                parser.load(imageUrl, function (videoItem) {
                    player.setVideoItem(videoItem);
                    player.startAnimation();
                });
            } catch (error) {
                console.error('SVGA Player Error:', error);
                container.innerHTML = '';
                container.appendChild(pictureOf(imageUrl.replace('.svga', '.png'), width, height));
            }
        }

        if (typeof SVGA === 'undefined') {
            const script = document.createElement('script');
            script.src = '{{ asset('vendor/svgaplayerweb/svga.min.js') }}';
            script.onload = start;
            document.head.appendChild(script);
        } else {
            start();
        }
    }

    function renderAnimation() {
        const containerId = 'imageContainer{{ $oVip->id }}';
        if (document.getElementById(containerId)) {
            showImageAndMaybeInitSVGA(@json(getImagePath($oVip->img)), containerId, 'svgaCanvas{{ $oVip->id }}', 350, 350);
        }
    }

    // the gift a privilege gives, in the dialog
    function fetchGiftOvip(button) {
        fetch('/admin/gift-ovip?level=' + encodeURIComponent(button.dataset.level) + '&type=' + encodeURIComponent(button.dataset.type))
            .then(function (response) {
                if (!response.ok) { throw new Error('HTTP error! status: ' + response.status); }
                return response.json();
            })
            .then(function (data) {
                if (data.error) { throw new Error(data.error); }
                if (!(data && data.image_url)) { throw new Error('No image URL in response'); }
                document.getElementById('giftTitle').textContent = data.title || '';
                showImageAndMaybeInitSVGA(data.image_url, 'giftImageContainer', 'giftSvgaCanvas', 200, 200);
                window.adminModal.open('giftModal');
            })
            .catch(function (error) {
                console.error('Error fetching image:', error);
                window.adminToast({type: 'error', message: @json(__('api_responses.something_went_wrong'))});
            });
    }

    panelReady(function () {
        renderAnimation();
        document.querySelectorAll('.privilege-img').forEach(function (button) {
            button.addEventListener('click', function () { fetchGiftOvip(button); });
        });
    });
</script>

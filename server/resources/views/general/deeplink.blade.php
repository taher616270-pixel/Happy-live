<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ \App\Models\Language::isRtl(app()->getLocale()) ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@if (filled($appName)){{ $appName }} - @endif{{ __('Download App') }}</title>
    <link rel="stylesheet" href="{{ asset('vendor/fontawesome6/css/all.min.css') }}">
    <link rel="stylesheet" href="{{ asset('vendor/fonts/poppins/poppins.css') }}">
    @include('css.theme-token-values')
    <link rel="stylesheet" href="{{ asset_versioned('css/pages/deeplink.css') }}">
</head>
<body>
    <!-- Animated Background -->
    <div class="bg-animation" id="particles"></div>

    <div class="container">
        <div class="card">
            <!-- App Logo -->
            <div class="app-logo">
                <i class="fas fa-video"></i>
            </div>

            <!-- App Title -->
            <h1 class="app-title">{{ $appName }}</h1>
            <p class="app-subtitle">{{ __('Join us and enjoy the app!') }}</p>

            <!-- Features -->
            <div class="features">
                <div class="feature-item">
                    <i class="fas fa-users feature-icon"></i>
                    <span>{{ __('Connect') }}</span>
                </div>
            </div>

            @if ($openAppUrl)
                <a href="{{ $openAppUrl }}" id="open-app" class="store-btn">
                    <div class="btn-content">
                        <div class="store-text-large">{{ __('Open in app') }}</div>
                    </div>
                </a>
            @endif

            <div class="divider"></div>

            <!-- Download Section -->
            <h2 class="download-section-title">{{ __('Download Our App') }}</h2>

            <div id="download-buttons">
                <!-- Dynamic download buttons will be inserted here -->
            </div>

            <p class="footer-text">{{ __('Available on multiple platforms') }}</p>
        </div>
    </div>

<script>
    // Configuration
    const androidLink = "{{ $androidLink }}";
    const iosLink = "{{ $iosLink }}";
    const huaweiLink = "{{ $huaweiLink }}";

    const androidLogo = "{{ asset('images/android_logo_PNG27.png') }}";
    const appleLogo = "{{ asset('images/Apple-IOS-jpg.png') }}";
    const huaweiLogo = "{{ asset('images/huawel.jpg') }}";

    // Create animated background particles
    function createParticles() {
        const particlesContainer = document.getElementById('particles');
        const particleCount = 20;

        for (let i = 0; i < particleCount; i++) {
            const particle = document.createElement('div');
            particle.className = 'particle';

            const size = Math.random() * 60 + 20;
            particle.style.setProperty('--size', `${size}px`);
            particle.style.setProperty('--left', `${Math.random() * 100}%`);
            particle.style.setProperty('--delay', `${Math.random() * 15}s`);
            particle.style.setProperty('--time', `${Math.random() * 10 + 10}s`);

            particlesContainer.appendChild(particle);
        }
    }

    // Device detection functions
    function isAndroid() {
        return /Android/i.test(navigator.userAgent);
    }

    function isIOS() {
        return /iPhone|iPad|iPod/i.test(navigator.userAgent);
    }

    function isHuawei() {
        return /Huawei|HONOR|HMSCore/i.test(navigator.userAgent);
    }

    // Create store buttons with enhanced design
    function showButtons() {
        const container = document.getElementById('download-buttons');
        let buttons = '';

        const playBtn = `
            <a href="${androidLink}" class="store-btn">
                <div class="btn-content">
                    <svg class="store-icon" viewBox="0 0 24 24" fill="currentColor">
                        <path d="M3,20.5V3.5C3,2.91 3.34,2.39 3.84,2.15L13.69,12L3.84,21.85C3.34,21.6 3,21.09 3,20.5M16.81,15.12L6.05,21.34L14.54,12.85L16.81,15.12M20.16,10.81C20.5,11.08 20.75,11.5 20.75,12C20.75,12.5 20.5,12.92 20.16,13.19L17.89,14.5L15.39,12L17.89,9.5L20.16,10.81M6.05,2.66L16.81,8.88L14.54,11.15L6.05,2.66Z"/>
                    </svg>
                    <div class="store-text">
                        <div class="store-text-small">GET IT ON</div>
                        <div class="store-text-large">Google Play</div>
                    </div>
                </div>
            </a>
        `;

        const appleBtn = `
            <a href="${iosLink}" class="store-btn">
                <div class="btn-content">
                    <svg class="store-icon" viewBox="0 0 24 24" fill="currentColor">
                        <path d="M17.05,20.28C16.03,21.23 14.96,20.74 13.94,20.23C12.86,19.71 11.85,19.66 10.71,20.23C9.33,20.92 8.58,20.37 7.67,19.36C3.17,14.5 3.88,7.36 9.11,7.08C10.37,7.15 11.23,7.82 12.01,7.88C13.17,7.65 14.29,6.96 15.53,7.05C16.99,7.16 18.1,7.72 18.83,8.75C15.84,10.46 16.5,14.43 19.22,15.55C18.67,17 17.96,18.43 17.04,20.26M12.03,7C11.88,5.06 13.43,3.41 15.24,3.2C15.5,5.38 13.13,7.11 12.03,7Z"/>
                    </svg>
                    <div class="store-text">
                        <div class="store-text-small">Download on the</div>
                        <div class="store-text-large">App Store</div>
                    </div>
                </div>
            </a>
        `;

        const huaweiBtn = `
            <a href="${huaweiLink}" class="store-btn">
                <div class="btn-content">
                    <svg class="store-icon" viewBox="0 0 24 24" fill="currentColor">
                        <path d="M12,2A10,10 0 0,1 22,12A10,10 0 0,1 12,22A10,10 0 0,1 2,12A10,10 0 0,1 12,2M12,4A8,8 0 0,0 4,12A8,8 0 0,0 12,20A8,8 0 0,0 20,12A8,8 0 0,0 12,4M12,6A6,6 0 0,1 18,12A6,6 0 0,1 12,18A6,6 0 0,1 6,12A6,6 0 0,1 12,6Z"/>
                    </svg>
                    <div class="store-text">
                        <div class="store-text-small">EXPLORE IT ON</div>
                        <div class="store-text-large">AppGallery</div>
                    </div>
                </div>
            </a>
        `;

        // Device-specific button display logic
        if (isAndroid()) {
            buttons += playBtn;
        } else if (isIOS()) {
            buttons += appleBtn;
        } else if (isHuawei()) {
            buttons += huaweiBtn;
        } else {
            // Desktop: Show all buttons
            buttons += playBtn + appleBtn + huaweiBtn;
        }

        container.innerHTML = buttons;
    }

    // Initialize on page load
    document.addEventListener('DOMContentLoaded', function() {
        createParticles();
        showButtons();
    });
</script>
</body>
</html>

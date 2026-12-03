{{-- The words (and the address) a panel script of this feature reads from data-* : an element nobody sees. --}}
<div id="{{ $id }}" hidden @isset($url) data-url="{{ $url }}" @endisset data-translations="{{ json_encode($translations) }}"></div>

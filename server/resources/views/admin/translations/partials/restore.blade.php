{{-- Bring one deleted language back. --}}
<form method="POST" action="{{ admin_url('languages/' . $language->id . '/restore') }}">
    @csrf
    <button class="pnl-btn pnl-btn--secondary pnl-btn--sm">{{ __('translations_screen.restore') }}</button>
</form>

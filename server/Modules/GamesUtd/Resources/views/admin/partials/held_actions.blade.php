{{-- The two buttons of a held win: pay it, or leave it unpaid with a note. The page asks for a confirmation
     first. --}}
<div class="pnl-actions">
    <form action="{{ url('admin/game-studio-held/release') }}" method="POST" data-confirm="{{ __('Pay this win to the player?') }}">
        @csrf
        <input type="hidden" name="id" value="{{ $id }}">
        <button type="submit" class="pnl-btn pnl-btn--primary pnl-btn--sm">{{ __('Pay') }}</button>
    </form>
    <form action="{{ url('admin/game-studio-held/decline') }}" method="POST" data-confirm="{{ __('Leave this win unpaid?') }}">
        @csrf
        <input type="hidden" name="id" value="{{ $id }}">
        <input type="text" name="note" maxlength="190" class="pnl-input" placeholder="{{ __('Note (optional)') }}" aria-label="{{ __('Note (optional)') }}">
        <button type="submit" class="pnl-btn pnl-btn--secondary pnl-btn--sm">{{ __('Leave unpaid') }}</button>
    </form>
</div>

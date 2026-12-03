{{-- One cell of the languages table (kit): the name (in its own language, then the English one and the code), the direction as a kit badge, the on/off state as a kit switch (saves at once), "set default" / "translate" / "delete" as kit buttons (delete asks first), the translation progress of the three text sets as kit
     progress bars with their percentage, in one cell. --}}
@switch ($kind)
    @case ('name')
        <bdi class="pnl-ucell__name">{{ $language->native_name ?: $language->name }}</bdi>
        <span class="pnl-ucell__ids">@if ($language->native_name && $language->native_name !== $language->name){{ $language->name }} · @endif<bdi dir="ltr">{{ $language->code }}</bdi></span>
        @break
    @case ('completion')
        <span class="pnl-stack">
            @foreach ($parts as $part)
                @include('admin.languages.cell', ['kind' => 'complete', 'label' => __('translations_screen.complete') . ' - ' . $part['label'], 'percent' => $part['percent'], 'prefix' => $part['label']])
            @endforeach
        </span>
        @break
    @case ('direction')
        <x-panel.badge :tone="$language->direction === 'RTL' ? 'info' : 'neutral'">{{ $language->direction === 'RTL' ? __('Right to Left (RTL)') : __('Left to Right (LTR)') }}</x-panel.badge>
        @break
    @case ('enabled')
        {{-- the switch saves at once; the default language is always on, so its switch is locked --}}
        @php $on = $language->is_default || $language->is_enabled; @endphp
        <form method="POST" action="{{ admin_url('languages/' . $language->id . '/enabled') }}">
            @csrf
            <input type="hidden" name="enabled" value="0">
            <x-panel.switch-input name="enabled" :checked="$on" :disabled="$language->is_default || ! ($canEdit ?? false)" data-autosubmit aria-label="{{ $on ? __('Enabled') : __('Disabled') }}: {{ $language->name }}" />
        </form>
        @break
    @case ('default')
        {{-- every row has the same button; the current default's is disabled; a disabled language asks first (choosing it also enables it) --}}
        @if ($language->is_default)
            <button type="button" class="pnl-btn pnl-btn--secondary pnl-btn--sm" disabled aria-disabled="true">{{ __('Default') }}</button>
        @elseif (($missing ?? 0) > 0)
            {{-- the default is what an empty text falls back to: a language with texts still to translate cannot be chosen (the server refuses too) --}}
            <button type="button" class="pnl-btn pnl-btn--secondary pnl-btn--sm" disabled aria-disabled="true" title="{{ __('translations_screen.cannot_default', ['missing' => $missing]) }}">{{ __('set default language') }}</button>
            <span class="pnl-hint pnl-block">{{ __('translations_screen.cannot_default', ['missing' => $missing]) }}</span>
        @else
            <form method="POST" action="{{ admin_url('languages/' . $language->id . '/make-default') }}" @unless ($language->is_enabled) data-confirm="{{ __('This language is disabled. It will be enabled and set as the default language.') }}" @endunless>
                @csrf
                <button type="submit" class="pnl-btn pnl-btn--secondary pnl-btn--sm">{{ __('set default language') }}</button>
            </form>
        @endif
        @break
    @case ('complete')
        @if ($percent === null)
            <span class="pnl-dash">@isset($prefix){{ $prefix }} @endisset—</span>
        @else
            <span class="pnl-meter">@isset($prefix)<span class="pnl-ucell__ids">{{ $prefix }}</span>@endisset<span class="pnl-progress {{ $percent >= 100 ? 'pnl-progress--success' : '' }}" role="progressbar" aria-valuenow="{{ $percent }}" aria-valuemin="0" aria-valuemax="100" aria-label="{{ $label }}" style="--v:{{ $percent }}%"><i></i></span><bdi dir="ltr" class="pnl-num">{{ $percent }}%</bdi></span>
        @endif
        @break
    @case ('translate')
        <a class="pnl-btn pnl-btn--secondary pnl-btn--sm" href="{{ admin_url('translations') . '?' . http_build_query(['language' => $language->code]) }}">{{ __('translations_screen.translate') }}</a>
        @break
    @case ('delete')
        @unless ($language->is_default)
            <form method="POST" action="{{ admin_url('languages/' . $language->id . '/delete') }}" data-confirm="{{ __('translations_screen.delete_language') }}: {{ $language->name }}?" data-confirm-tone="danger">
                @csrf
                <button type="submit" class="pnl-btn pnl-btn--ghost pnl-btn--sm pnl-btn--danger-text">{{ __('translations_screen.delete_language') }}</button>
            </form>
        @endunless
        @break
@endswitch

{{-- The form of one theme: its name, and for each page (grouped by the feature that owns it) the look to wear. A page left on "Default" draws its own look. --}}
<form method="POST" action="{{ admin_url('themes') }}" id="{{ $form }}">@csrf
    @if ($theme !== null)<input type="hidden" name="id" value="{{ $theme->id }}">@endif
    <x-panel.field :label="__('Name')" for="{{ $form }}-name" required><input id="{{ $form }}-name" name="name" class="pnl-input" value="{{ $theme?->name }}" maxlength="120" required></x-panel.field>
    @foreach ($groups as $feature => $points)
        <x-panel.form-section :title="$titles[$feature] ?? $feature" :columns="1">
            @foreach ($points as $point => $d)
                @php $current = $picked[$point] ?? ''; @endphp
                <x-panel.field :label="__($d['label'])" for="{{ $form }}-{{ str_replace('.', '-', $point) }}">
                    <div class="pnl-selectwrap"><select id="{{ $form }}-{{ str_replace('.', '-', $point) }}" name="looks[{{ $point }}]" class="pnl-select">
                        <option value="" @selected($current === '')>{{ __('Default') }} ({{ __($d['looks'][$d['default']]['label']) }})</option>
                        @foreach ($d['looks'] as $id => $look)
                            @continue($id === $d['default'])
                            <option value="{{ $id }}" @selected($current === $id)>{{ __($look['label']) }}</option>
                        @endforeach
                    </select></div>
                    <div class="thg-formshots">
                        @foreach ($d['looks'] as $id => $look)
                            @continue($look['preset_only'] ?? false)
                            <figure>@include('themes::admin.shot', ['point' => $point, 'look' => $id, 'preview' => $look['preview'] ?? null, 'alt' => __($d['label'])])<figcaption>{{ __($look['label']) }}</figcaption></figure>
                        @endforeach
                    </div>
                </x-panel.field>
            @endforeach
        </x-panel.form-section>
    @endforeach
</form>

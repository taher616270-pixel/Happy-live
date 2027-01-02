{{-- one level of the ladder (agency_target_levels.blade.php): the host's diamonds, their dollar value at the coin price (shown), the
     conditions and the four percentages, each with the dollars it pays beside it (worked out by the page as typed, by the server on save);
     $i is the row index (or __INDEX__ in the template) --}}
@php
    $err = fn (string $key) => $errors instanceof \Illuminate\Support\ViewErrorBag || $errors instanceof \Illuminate\Support\MessageBag ? $errors->first("levels.$i.$key") : '';
    $parts = ['host', 'agency'] + ($bdInstalled ? [2 => 'bd'] : []) + [3 => 'app'];
@endphp
<tr data-level>
    <td class="lvl" data-label="{{ __('agency_target_settings_level') }}">{{ is_numeric($i) ? $i + 1 : '' }}</td>
    <td class="is-block" data-label="{{ __('agency_target_settings_threshold') }}">
        <div class="pnl-stack">
            <input type="text" class="pnl-input pnl-num {{ $err('threshold') ? 'is-invalid' : '' }}" id="levels-{{ $i }}-threshold" name="levels[{{ $i }}][threshold]" inputmode="numeric" dir="ltr" autocomplete="off" value="{{ is_numeric($row['threshold'] ?? null) ? number_format((int) $row['threshold']) : ($row['threshold'] ?? '') }}" data-diamonds>
            @if ($err('threshold'))<div class="pnl-error">{{ $err('threshold') }}</div>@endif
            <div class="pnl-hint pnl-nowrap" data-value>{{ __('agency_target_value') }}: <span dir="ltr" class="pnl-num" data-value-usd>—</span></div>
        </div>
    </td>
    <td class="is-block" data-label="{{ __('agency_target_settings_hours_days') }}">
        <div class="pnl-stack">
            <label class="pnl-hint" for="levels-{{ $i }}-hours">{{ __('Hours') }}</label>
            <input type="number" class="pnl-input {{ $err('hours') ? 'is-invalid' : '' }}" id="levels-{{ $i }}-hours" name="levels[{{ $i }}][hours]" inputmode="numeric" min="0" step="1" dir="ltr" value="{{ $row['hours'] ?? '' }}">
            <label class="pnl-hint" for="levels-{{ $i }}-days">{{ __('Days') }}</label>
            <input type="number" class="pnl-input {{ $err('days') ? 'is-invalid' : '' }}" id="levels-{{ $i }}-days" name="levels[{{ $i }}][days]" inputmode="numeric" min="0" step="1" dir="ltr" value="{{ $row['days'] ?? '' }}">
        </div>
        @if ($err('hours') || $err('days'))<div class="pnl-error">{{ $err('hours') ?: $err('days') }}</div>@endif
    </td>
    @foreach ($parts as $part)
        <td class="is-block" data-label="{{ __('agency_target_part_' . $part) }}">
            <div class="pnl-stack">
                <div class="pnl-group" dir="ltr"><input type="number" class="pnl-input {{ $err($part . '_percent') ? 'is-invalid' : '' }}" id="levels-{{ $i }}-{{ $part }}_percent" name="levels[{{ $i }}][{{ $part }}_percent]" inputmode="decimal" min="0" max="100" step="0.01" value="{{ $row[$part . '_percent'] ?? '' }}" data-percent="{{ $part }}"><span class="pnl-addon">%</span></div>
                <div class="pnl-hint pnl-nowrap" dir="ltr" data-share="{{ $part }}">—</div>
                @if ($part === 'app')<x-panel.badge tone="accent" data-total>{{ __('agency_target_total') }} <span dir="ltr" data-total-value>100%</span></x-panel.badge>@endif
                @if ($err($part . '_percent'))<div class="pnl-error">{{ $err($part . '_percent') }}</div>@endif
            </div>
        </td>
    @endforeach
    <td class="pnl-table__actions" data-label="{{ __('Actions') }}">
        <x-panel.button variant="ghost" size="icon" icon="fa fa-trash" data-remove-level :aria-label="__('agency_target_settings_remove_level')" />
    </td>
</tr>

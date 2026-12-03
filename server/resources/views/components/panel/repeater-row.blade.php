{{-- One row of <x-panel.repeater> (docs/PANEL-UI-KIT.md): never used on its own. index is the row's number, or __INDEX__ in the template the page clones. --}}
@props(['name', 'fields', 'row' => [], 'index', 'id'])
@php
    $row = is_array($row) ? $row : [];
    $bag = isset($errors) ? $errors : null;
    $control = fn (array $f, string $key) => $name . '[' . $index . '][' . $key . ']';
@endphp
<li class="pnl-repeater__row" data-repeater-row>
    <button type="button" class="pnl-repeater__handle" data-repeater-handle aria-label="{{ __('Drag to move') }}"><i class="fa fa-grip-vertical" aria-hidden="true"></i></button>
    <div class="pnl-repeater__fields">
        @foreach ($fields as $f)
            @php
                $key = $f['key'];
                $type = $f['type'] ?? 'text';
                $value = $row[$key] ?? ($f['default'] ?? '');
                $fieldId = $id . '-' . $index . '-' . $key;
                $error = $bag && $index !== '__INDEX__' ? $bag->first($name . '.' . $index . '.' . $key) : null;
                $link = null;
                if ($type === 'text' && ! empty($f['translate']) && isset($row['id']) && $row['id'] !== '' && class_exists(\App\Support\I18n\SingleLanguageField::class)) {
                    $link = \App\Support\I18n\SingleLanguageField::help($f['translate']['table'], $row['id'], $f['translate']['field']);
                }
            @endphp
            @if ($type === 'hidden')
                <input type="hidden" name="{{ $control($f, $key) }}" value="{{ $value }}">
            @else
                <x-panel.field :label="$f['label'] ?? ''" :for="$fieldId" :error="$error" :required="! empty($f['required'])">
                    @if ($type === 'select')
                        <div class="pnl-selectwrap">
                            <select class="pnl-select" id="{{ $fieldId }}" name="{{ $control($f, $key) }}">
                                @foreach ($f['options'] ?? [] as $optionValue => $optionLabel)
                                    <option value="{{ $optionValue }}" @selected((string) $value === (string) $optionValue)>{{ $optionLabel }}</option>
                                @endforeach
                            </select>
                        </div>
                    @elseif ($type === 'number')
                        <input class="pnl-input" type="number" id="{{ $fieldId }}" name="{{ $control($f, $key) }}" dir="ltr" value="{{ $value }}" @isset($f['min']) min="{{ $f['min'] }}" @endisset @isset($f['max']) max="{{ $f['max'] }}" @endisset @isset($f['step']) step="{{ $f['step'] }}" @endisset @if (! empty($f['required'])) required @endif>
                    @else
                        <input class="pnl-input" id="{{ $fieldId }}" name="{{ $control($f, $key) }}" maxlength="{{ $f['maxlength'] ?? 191 }}" value="{{ $value }}" @isset($f['placeholder']) placeholder="{{ $f['placeholder'] }}" @endisset @if (! empty($f['required'])) required @endif>
                    @endif
                    @if ($link)
                        <span class="pnl-hint">{!! $link !!}</span>
                    @endif
                </x-panel.field>
            @endif
        @endforeach
    </div>
    <div class="pnl-repeater__tools">
        <x-panel.button variant="ghost" size="icon" icon="fa fa-arrow-up" data-repeater-up>{{ __('Move up') }}</x-panel.button>
        <x-panel.button variant="ghost" size="icon" icon="fa fa-arrow-down" data-repeater-down>{{ __('Move down') }}</x-panel.button>
        <x-panel.button variant="ghost" size="icon" icon="fa fa-trash" data-repeater-remove>{{ __('Remove') }}</x-panel.button>
    </div>
</li>

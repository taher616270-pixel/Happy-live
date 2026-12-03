
 @php
    $enabledLanguages = Cache::rememberForever('languages', function () {
        return \App\Models\Language::where('is_enabled', true)
            ->pluck('name', 'code')
            ->toArray();
    });

    $languages = $enabledLanguages;

    // default first tab
    $defaultLang = array_key_first($languages);

    // previously selected tab (restore)
    $selectedLang = request()->input('tab', $defaultLang);

    // One translated text column, a tab per enabled language: 'title' unless the
    // screen names its column ($field) and its label ($label).
    $field = $field ?? 'title';
    $label = $label ?? __('Title');

    // $model is the row on edit, but an empty array [] on create (the controllers
    // pass [] to form()). Reading a property on an array 500s, so resolve the
    // values defensively for both shapes.
    $titles = is_object($model) ? ($model->{$field} ?? []) : (is_array($model) ? ($model[$field] ?? []) : []);
    if (!is_array($titles)) {
        $decoded = json_decode($titles, true);
        $titles = is_array($decoded) ? $decoded : [];
    }
@endphp

@foreach ($languages as $code => $langLabel)
    <div class="pnl-field">
        <label class="pnl-label" for="{{ $field }}-{{ $code }}">{{ $label }} ({{ $langLabel }})</label>
        <input type="text"
               id="{{ $field }}-{{ $code }}"
               name="{{ $field }}[{{ $code }}]"
               class="pnl-input"
               dir="{{ \App\Models\Language::isRtl($code) ? 'rtl' : 'ltr' }}"
               value="{{ old("$field.$code", $titles[$code] ?? '') }}">
    </div>
@endforeach

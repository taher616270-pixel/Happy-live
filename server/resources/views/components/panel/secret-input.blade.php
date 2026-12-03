{{-- A stored secret's box (a gateway's key, a token): never echoed into the page - an empty box means "unchanged" (SettingsService::set drops a
     blank write to a GatewaySecrets key), so it is never `required`. The placeholder says whether one is saved: the feature that owns the setting
     knows its key and passes :saved (bool); without it the box asks the 'secrets.is_saved' feature call (the gateways answer it), and when nobody
     owns that call it says "not saved". actions (slot): a button beside the box ("Generate"), drawn in one row with it; span: the field fills both grid columns. hint: the field's hint line (what the key looks like, "starts with AC"). col: an extra class of the
     caller's layout, nothing by default. --}}
@props(['name', 'label' => null, 'col' => '', 'saved' => null, 'hint' => null, 'span' => false])
@php($isSaved = $saved !== null ? (bool) $saved : (bool) \App\Support\FeatureCalls::call('secrets.is_saved', false, $name))
<x-panel.field :label="$label ?: ''" :for="$name" :hint="$hint" :span="(bool) $span" :class="$col">
    @if (isset($actions) && ! $actions->isEmpty())<div class="pnl-copyfield">@endif
    <input type="password" id="{{ $name }}" name="{{ $name }}" autocomplete="new-password" class="pnl-input" @if ($hint !== null && $hint !== '') aria-describedby="{{ $name }}-hint" @endif
           placeholder="{{ $isSaved ? __('admin.secret_saved') : __('admin.secret_enter') }}" value="">
    @if (isset($actions) && ! $actions->isEmpty()){{ $actions }}</div>@endif
</x-panel.field>

{{-- #767: one mic picture control = the kit's image-slot. Shows ONE picture - the custom one, else the default (with a "Default" badge).
     Params: $label, $inputName, $previewKey, $current (stored path|null), $defaultUrl (absolute url), $resetFormId (string|null),
             $hint (optional), $srLabel (optional screen-reader text), $isDefault (optional: true when the shown picture is not an upload of this control) --}}
@php($hasCustom = isset($isDefault) ? ! $isDefault : ! empty($current))
<x-panel.image-slot :label="$label" :name="$inputName" :is-default="! $hasCustom" :reset-form="$resetFormId ?? null" :hint="$hint ?? null" :sr-label="$srLabel ?? null">
    {!! ! empty($current)
        ? \App\Admin\Support\GridImage::productPath($current, $previewKey, 'auto', \App\Admin\Support\GridImage::SIZE_LG)
        : \App\Admin\Support\GridImage::product($defaultUrl, $previewKey, 'auto', \App\Admin\Support\GridImage::SIZE_LG) !!}
</x-panel.image-slot>

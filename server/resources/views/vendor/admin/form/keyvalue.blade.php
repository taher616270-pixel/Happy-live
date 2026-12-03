{{--
    Local override of admin::form.keyvalue — the vendor view marks every KEY
    input `required`.

    This field sits inside a COLLAPSED fieldset in a form, and a required
    control the user cannot see is one the browser cannot focus. Chrome then
    refuses to submit the whole form and only whispers it to the console:

        An invalid form control with name='key_json[keys][]' is not focusable.

    Nothing appears on screen. The save button simply stops working, and the
    admin has no way to find out why — one blank row in a section they never
    opened bricks the entire form.

    So the browser no longer blocks the submit; blank rows are dropped
    server-side instead; a new form starts with no placeholder row (see the form's saving hook), which is where a
    rule like this can actually explain itself.
--}}
@php $kit = \App\Admin\Form\KitField::props(get_defined_vars(), $errors ?? null); @endphp
<x-panel.field :label="$kit['label']" :for="$kit['for']" :hint="$kit['hint']" :error="$kit['error']" :required="$kit['required']" span>
    <table class="pnl-table pnl-kv">
        <thead>
        <tr>
            <th>{{ __('Key') }}</th>
            <th>{{ __('Value') }}</th>
            <th class="w-act"></th>
        </tr>
        </thead>
        <tbody class="kv-{{$column}}-table">
        @foreach(collect(old("{$column}.keys", ($value ?: [])))->reject(fn ($v, $k) => (string) $k === '' && ($v === '' || $v === null)) as $k => $v)
            @php
                $keysErrorKey = "{$column}.keys.{$loop->index}";
                $valsErrorKey = "{$column}.values.{$loop->index}";
            @endphp
            <tr>
                <td data-label="{{ __('Key') }}">
                    <input name="{{ $name }}[keys][]" value="{{ old("{$column}.keys.{$k}", $k) }}" class="pnl-input @if ($errors->has($keysErrorKey)) is-invalid @endif" aria-label="{{ __('Key') }}">
                    @foreach($errors->get($keysErrorKey) as $message)<span class="pnl-error" role="alert"><i class="fa fa-exclamation-circle" aria-hidden="true"></i>{{ $message }}</span>@endforeach
                </td>
                <td data-label="{{ __('Value') }}">
                    <input name="{{ $name }}[values][]" value="{{ old("{$column}.values.{$k}", $v) }}" class="pnl-input @if ($errors->has($valsErrorKey)) is-invalid @endif" aria-label="{{ __('Value') }}">
                    @foreach($errors->get($valsErrorKey) as $message)<span class="pnl-error" role="alert"><i class="fa fa-exclamation-circle" aria-hidden="true"></i>{{ $message }}</span>@endforeach
                </td>
                <td class="w-act">
                    <x-panel.button size="sm" icon="fa fa-trash" class="{{$column}}-remove">{{ __('admin.remove') }}</x-panel.button>
                </td>
            </tr>
        @endforeach
        </tbody>
        <tfoot>
            <tr>
                <td colspan="3" class="w-act">
                    <x-panel.button size="sm" variant="primary" icon="fa fa-plus" class="{{ $column }}-add">{{ __('Add') }}</x-panel.button>
                </td>
            </tr>
        </tfoot>
    </table>
    <template class="{{$column}}-tpl">
        <tr>
            <td data-label="{{ __('Key') }}"><input name="{{ $name }}[keys][]" class="pnl-input" aria-label="{{ __('Key') }}"></td>
            <td data-label="{{ __('Value') }}"><input name="{{ $name }}[values][]" class="pnl-input" aria-label="{{ __('Value') }}"></td>
            <td class="w-act"><x-panel.button size="sm" icon="fa fa-trash" class="{{$column}}-remove">{{ __('admin.remove') }}</x-panel.button></td>
        </tr>
    </template>
</x-panel.field>

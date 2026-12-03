{{-- A laravel-admin widget form (a tool form, a modal's form, a settings form built in PHP; form engine): its fields one under the other on the kit
     (they are the kit's own field views) and a Save button at the end; the AdminLTE box-body / box-footer and the reset button are gone. --}}
<form {!! $attributes !!}>
    <div class="fields-group pnl-form">
        @foreach ($fields as $field)
            {!! $field->render() !!}
        @endforeach
    </div>
    @if ($method != 'GET')
        <input type="hidden" name="_token" value="{{ csrf_token() }}">
    @endif
    @if (in_array('submit', $buttons))
        <div class="pnl-actions pnl-formactions">
            <button type="submit" class="pnl-btn pnl-btn--primary"><i class="fa fa-check" aria-hidden="true"></i><span>{{ __('Save') }}</span></button>
        </div>
    @endif
</form>

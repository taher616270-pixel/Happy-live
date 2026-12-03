{{-- laravel-admin's toastr partial printed the message inside '...' unescaped, so an apostrophe in a translated
     message (Turkish URL'si) or in an exception text broke the script and the user never saw the notice. The message
     goes through @json (quotes, </script> and & escaped) and the type is limited to the four toastr methods. --}}
@if(Session::has('toastr'))
    @php
        $toastr     = Session::pull('toastr');
        $type       = \Illuminate\Support\Arr::get($toastr->get('type'), 0, 'success');
        $type       = in_array($type, ['success', 'error', 'info', 'warning'], true) ? $type : 'info';
        $message    = \Illuminate\Support\Arr::get($toastr->get('message'), 0, '');
        $options    = json_encode($toastr->get('options', []), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    @endphp
    <script>
        $(function () {
            toastr.{{ $type }}(@json($message), null, {!! $options !!});
        });
    </script>
@endif

{{-- The answer of the last action on a translation screen: the kit alert in the tone of what happened (saved = success, refused = danger). --}}
@if (session('status'))
    <x-panel.alert tone="success">{{ session('status') }}@if (! empty($reportName)) <a href="{{ admin_url('translations/report/' . $reportName) }}">{{ $reportName }}</a>@endif</x-panel.alert>
@endif
@if ($errors->any())
    <x-panel.alert tone="danger">{{ $errors->first() }}</x-panel.alert>
@endif

<!DOCTYPE html>
<html lang="ar">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="{{ asset('vendor/bootstrap4/css/bootstrap.min.css') }}">
</head>
<body>
    <div class="container mt-5">
        <h1> {{@$agency->name}}</h1>
        <table class="table table-bordered">
            <thead>
                <tr>
                    <th>{{__('sender')}}</th>
                    <th>{{__('sender id')}}</th>
                    <th>{{__('receiver')}}</th>
                    <th>{{__('receiver id')}}</th>
                    <th>{{__('type')}}</th>
                    <th>{{__('amount')}}</th>
                    <th>{{__('coins')}}</th>
                    <th>{{__('date')}}</th>


                </tr>
            </thead>
            <tbody>
                @foreach($charges as $charge)
                @php
                    $sender = \Modules\Wallet\Services\Charges\ChargePartyPresenter::getChargerInfo($charge);
                    $receiver = \Modules\Wallet\Services\Charges\ChargePartyPresenter::getReceiverInfo($charge);
                @endphp
                    <tr>
                        <td>{{ $sender['name'] }}</td>
                        <td>{{ $sender['uid'] }}</td>
                        <td>{{ $receiver['name'] }}</td>
                        <td>{{ $receiver['uid'] }}</td>
                        <td>{{ $charge->user_type }}</td>
                        <td>{{ $charge->usd !== null ? '$' . number_format($charge->usd, 2) : 0 }}</td>
                        <td>{{ $charge->amount }}</td>
                        <td>{{ $charge->created_at }}</td>

                @endforeach
            </tbody>
        </table>
    </div>
</body>
</html>

<!-- resources/views/pdf/target.blade.php -->

@php

    $logo = getAppLogo();

    // The admin's six, as the palette computes the light look. Both engines that read this view (mPDF for the PDF, PhpSpreadsheet for the
    // Excel) take a literal colour and paint nothing for a CSS variable, so every colour is printed here, from the palette, and none is typed in the file.
    $pc = \App\Support\PanelColors::resolved()['light'];

    // the export's own columns only (AgencyTargetSettingsController::EXPORT_COLUMNS), whoever renders the view
    $selectedColumns = \Modules\Targets\Http\Controllers\Admin\AgencyTargetSettingsController::exportColumns($selectedColumns ?? []);
@endphp

<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>{{ \App\Services\SettingsService::brandName() }} - {{ __('Earnings Policy') }}</title>
    <style>
        body {
            font-family: 'dejavu sans', sans-serif; /* Use the font you configured */
            direction: rtl;
            text-align: right;
            background-color: {{ $pc['background'] }};
            color: {{ $pc['text'] }};
        }
        thead.custom-header, thead.custom-header th {
            background-color: {{ $pc['primary'] }};
            color: {{ $pc['on_primary'] }};
        }
        h1.green-bordered {
            border: 2px solid {{ $pc['success_ink'] }};
            padding: 10px;
            display: inline-block;
            margin-bottom: 20px;
        }
        table {
            border-collapse: collapse;
            width: 100%;
        }
        th, td {
            border: 1px solid {{ $pc['text'] }};
            padding: 8px;
            text-align: center;
        }
        tbody td {
            background-color: {{ $pc['card'] }};
            color: {{ $pc['text'] }};
        }
        .content-wrapper {
            display: flex;
            align-items: flex-start;
            gap: 20px;
        }
        .app-logo img {
            max-width: 160px;
        }
    </style>
</head>
<body>

    <h1 class="green-bordered">{{ \App\Services\SettingsService::brandName() }} {{ __('Earnings Policy') }}</h1>

    <div class="content-wrapper">
        <table>
            <thead class="custom-header">
            <tr>
                @foreach($selectedColumns as $column)
                    <th>{{ __(\Modules\Targets\Http\Controllers\Admin\AgencyTargetSettingsController::EXPORT_LABELS[$column]) }}</th>
                @endforeach
            </tr>
            </thead>

            <tbody>
            @foreach($targets as $target)
                <tr>
                    @foreach($selectedColumns as $column)
                        {{-- the export's columns, escaped. The dollars are the saved amounts and the value at the generation's coin price
                             (AgencyTargetSettingsController::exportRows); the old percentage columns priced a percentage at the old target rate --}}
                        <td>
                            @if ($column === 'target_no')
                                {{ $loop->parent->index + 1 }}
                            @elseif ($column === 'diamonds')
                                {{ $target->diamonds }}
                            @elseif (in_array($column, ['value', 'host_usd', 'agency_usd', 'bd_usd', 'app_usd'], true))
                                {{ ($target->{'export_' . $column} ?? null) === null ? '—' : '$' . $target->{'export_' . $column} }}
                            @elseif ($column === 'hours')
                                {{ $target->hours }}
                            @elseif ($column === 'days')
                                {{ $target->days }}
                            @endif
                        </td>
                    @endforeach
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>

</body>
</html>


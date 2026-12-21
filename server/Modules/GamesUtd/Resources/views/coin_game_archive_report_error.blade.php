@extends('panel.document')

@section('title', __('Error - Duplicate Orders Report'))

@section('content')
    <x-panel.card :title="__('An error occurred in the report')" icon="fa fa-exclamation-circle" tone="danger">
        <x-panel.alert tone="danger">{{ __('Please check the database connection and try again') }}</x-panel.alert>
        <x-slot:foot>
            <x-panel.button variant="primary" :href="$retry">{{ __('games_utd::dashboard.try_again') }}</x-panel.button>
        </x-slot:foot>
    </x-panel.card>
@endsection

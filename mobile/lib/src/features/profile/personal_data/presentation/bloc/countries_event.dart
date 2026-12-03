part of 'package:general/src/features/profile/personal_data/presentation/bloc/countries_bloc.dart';

sealed class CountriesEvent extends Equatable {
  final CountryEntity? countryEntity;

  const CountriesEvent({this.countryEntity});

  @override
  List<Object?> get props => [countryEntity];
}

final class FetchCountriesEvent extends CountriesEvent {
  final bool? isLoading;

  const FetchCountriesEvent({this.isLoading = true});
}

final class SelectedCountryEvent extends CountriesEvent {
  final String countryId;
  final bool? isNullCountry;

  const SelectedCountryEvent({
    this.countryId = '',
    super.countryEntity,
    this.isNullCountry = false,
  });
}

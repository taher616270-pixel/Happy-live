part of 'package:general/src/features/profile/personal_data/presentation/bloc/countries_bloc.dart';

class CountriesState extends Equatable {
  final RequestState requestState;
  final String countryId;
  final List<CountryEntity> countries;
  final CountryEntity? countryEntity;

  const CountriesState({
    this.requestState = RequestState.idle,
    this.countries = const [],
    this.countryEntity,
    this.countryId = '',
  });

  CountriesState copyWith({
    RequestState? requestState,
    List<CountryEntity>? countries,
    String? countryId,
    CountryEntity? countryEntity,
    bool isNullCountry = false,
  }) {
    return CountriesState(
      countryId: countryId ?? this.countryId,
      requestState: requestState ?? this.requestState,
      countries: countries ?? this.countries,
      countryEntity: isNullCountry ? null : countryEntity ?? this.countryEntity,
    );
  }

  @override
  List<Object?> get props => [
        requestState,
        countries,
        countryEntity,
        countryId,
      ];
}

import 'package:general/src/features/profile/personal_data/country_name_order.dart';
import 'package:general/src/features/profile/personal_data/domain/use_cases/fetch_countries_uc.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/profile/personal_data/domain/country_entity.dart';

part 'countries_event.dart';

part 'countries_state.dart';

class CountriesBloc extends Bloc<CountriesEvent, CountriesState> {
  final FetchCountriesUc _fetchCountriesUc;

  CountriesBloc(this._fetchCountriesUc) : super(const CountriesState()) {
    on<FetchCountriesEvent>(_fetchCountriesEvent);
    on<SelectedCountryEvent>(_selectCountryEvent);
  }

  Future<void> _fetchCountriesEvent(
    FetchCountriesEvent event,
    Emitter<CountriesState> emit,
  ) async {
    if (event.isLoading == true) {
      emit(state.copyWith(requestState: RequestState.loading));
    }

    final result = await _fetchCountriesUc();
    result.fold(
      (left) {
        emit(state.copyWith(requestState: RequestState.error));
      },
      (right) {
        // the server lists them newest first: the picker reads A to Z in the person's language
        final ordered = right.data == null ? null : sortedByCountryName(right.data!, (c) => c.name ?? '');
        emit(
          state.copyWith(
            requestState: RequestState.loaded,
            countries: ordered,
          ),
        );
      },
    );
  }

  void _selectCountryEvent(
    SelectedCountryEvent event,
    Emitter<CountriesState> emit,
  ) {
    Methods.printLog("country-entity -----> ${event.countryEntity}");
    emit(
      state.copyWith(
        countryEntity: event.countryEntity,
        countryId: event.countryId,
        isNullCountry: event.isNullCountry ?? false,
      ),
    );
  }
}

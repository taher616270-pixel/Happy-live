import 'package:general/src/features/profile/first_info/first_info_places.dart';
import 'dart:async';

import 'package:general/src/features/profile/personal_data/country_routes.dart';

import 'package:general/src/features/profile/personal_data/data/user_location.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/services/auth_service.dart';
import 'package:general/src/features/profile/personal_data/data/country_endpoints.dart';
import 'package:general/src/features/profile/personal_data/data/country_remote_data_source.dart';
import 'package:general/src/features/profile/personal_data/data/country_repository_imp.dart';
import 'package:general/src/features/profile/personal_data/domain/use_cases/fetch_countries_uc.dart';
import 'package:general/src/features/profile/personal_data/domain/use_cases/fetch_my_country_uc.dart';
import 'package:general/src/features/profile/personal_data/domain/use_cases/set_my_country_uc.dart';
import 'package:general/src/features/profile/personal_data/domain/country_repository.dart';
import 'package:general/src/features/profile/personal_data/presentation/bloc/countries_bloc.dart';
import 'package:general/src/features/profile/personal_data/presentation/bloc/my_country_cubit.dart';
import 'package:general/src/features/profile/personal_data/presentation/country_page.dart';
import 'package:general/src/features/profile/personal_data/add_info_country_field.dart';
import 'package:general/src/features/profile/personal_data/country_gate.dart';
import 'package:general/src/features/profile/personal_data/country_places.dart';

/// The country half of the personal data: the world list the app picks from, the user's own country (picked right after
/// sign-up and from the profile; forced when the server says `country_required`, frozen when `country_locked`). Called by [registerPersonalDataDependencies].
void registerCountryDependencies(GetIt di) {
  di.registerLazySingleton<BaseUserCountryRemoteDataSource>(
    () => UserCountryRemoteDataSource(dio: di<DioFactory>()),
  );
  di.registerLazySingleton<UserCountryRepository>(
    () => UserCountryRepositoryImp(di()),
  );
  di.registerLazySingleton<FetchCountriesUc>(() => FetchCountriesUc(di()));
  di.registerLazySingleton<FetchMyCountryUc>(() => FetchMyCountryUc(di()));
  di.registerLazySingleton<SetMyCountryUc>(() => SetMyCountryUc(di()));
  di.registerFactory<MyCountryCubit>(() => MyCountryCubit(di(), di(), di()));
  di.registerLazySingleton<CountriesBloc>(
    () => CountriesBloc(di()),
  );
  AuthService.allowPublic(UserCountryEndPoints.countries);
  registerUserCountryPlaces();
  Places.register(profileInfoFieldsPlace, userCountryFieldEntry);
  UserLocation.provideHeaders();
}

/// Where the device is goes to the server as request headers; asked once, never blocks the start.
Future<void> startCountry() async {
  unawaited(UserLocation.fetch());
  CountryGate.attach();
}

/// The names of the countries come from the server per language: a language change reads the list again.
void reloadCountriesOnLanguage() {
  di<CountriesBloc>().add(const FetchCountriesEvent());
}

Route<dynamic>? generateCountryRoute(RouteSettings settings) {
  switch (settings.name) {
    case UserCountryRoutes.countriesScreen:
      return MaterialPageRoute<bool>(
        settings: settings,
        builder: (_) => CountryPickerPage(
          forced: (settings.arguments as Map<String, Object?>?)?['forced'] == true,
        ),
      );
  }
  return null;
}

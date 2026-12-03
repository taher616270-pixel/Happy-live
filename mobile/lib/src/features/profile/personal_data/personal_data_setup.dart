import 'package:general/src/features/profile/first_info/first_info_places.dart';
import 'package:flutter/widgets.dart';
import 'package:get_it/get_it.dart';

import 'package:general/src/core/base/places.dart';
import 'package:general/src/features/profile/personal_data/country_setup.dart';
import 'package:general/src/features/profile/personal_data/personal_data_places.dart';

/// The user's personal data, the half of the profile that asks for it: the date of birth the form after a sign-up asks
/// for (the person must be of age), the birthday row of the edit screen, and the user's country (the world list, the
/// country picked after sign-up and from the profile, the flag next to names, the country filter of the home).
void registerPersonalDataDependencies(GetIt di) {
  Places.register(profileInfoFieldsPlace, birthdayFieldEntry);
  registerCountryDependencies(di);
}

Future<void> startPersonalData() => startCountry();

Future<void> reloadPersonalDataOnLanguage() async => reloadCountriesOnLanguage();

Route<dynamic>? generatePersonalDataRoute(RouteSettings settings) => generateCountryRoute(settings);

import 'dart:async';

import 'package:general/src/core/index.dart';
import 'package:general/src/core/user_data/user_data_bloc.dart';
import 'package:general/src/features/profile/personal_data/country_routes.dart';

/// `country_required` (the server's country mode `auto` and the account has no country): the user picks one before going
/// on. Watches the user's own data; when it says so, opens the country screen with no way back, and it closes by itself once
/// the country is stored. A container rebuild (sign-out, account switch) attaches again to the new account's data.
abstract final class CountryGate {
  static StreamSubscription<FetchUserDataState>? _sub;
  static bool _open = false;

  static void attach() {
    _sub?.cancel();
    _open = false;
    if (!di.isRegistered<FetchUserDataBloc>()) return;
    final bloc = di<FetchUserDataBloc>();
    _check(bloc.state);
    _sub = bloc.stream.listen(_check);
  }

  static void _check(FetchUserDataState state) {
    final extras = state.userEntity?.extras;
    if (_open || extras == null || !extras.flag('country_required')) return;
    final navigator = navKey.currentState;
    if (navigator == null) return;
    _open = true;
    navigator
        .pushNamed<bool>(UserCountryRoutes.countriesScreen, arguments: const {'forced': true})
        .whenComplete(() => _open = false);
  }
}

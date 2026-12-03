import 'package:general/src/core/base/first_info_gate.dart';
import 'package:general/src/core/base/place_view.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/base/sign_out_hooks.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/profile/first_info/sign_in_prefill.dart';
import 'package:general/src/core/services/auth_service.dart';
import 'package:general/src/features/profile/first_info/bloc/add_information_bloc.dart';
import 'package:general/src/features/profile/first_info/view/add_information_page.dart';
import 'package:general/src/features/profile/profile_end_points.dart';

/// The "tell us about yourself" screen of the profile: the bloc, the call it makes (`profile/update`), the screen in the base's
/// `first_info.screen` place, the prefill a sign-in hands it, and the clean-up when the session ends.
void registerFirstInfoDependencies(GetIt di) {
  di.registerLazySingleton<AddInformationBloc>(() => AddInformationBloc(addInfoUc: di()));

  // The form keeps what was typed; a different account signing in next must find it empty, also when the session ended on a 401.
  SignOutHooks.register('profile.first_info', () async {
    if (di.isRegistered<AddInformationBloc>()) {
      await di.resetLazySingleton<AddInformationBloc>(disposingFunction: (bloc) => bloc.close());
    }
  });

  AuthService.allowPublic(ProfileEndPoints.addInfo);

  Places.register(
    firstInfoPlace,
    PlaceEntry(id: 'profile', feature: 'profile', data: {
      'builder': ((BuildContext context, Map<String, Object?> args) => BlocProvider<AddInformationBloc>.value(
            value: di<AddInformationBloc>(),
            child: AddInformationPage(missing: [for (final field in (args['missing'] as List? ?? const [])) '$field']),
          )) as PlaceWidgetBuilder,
    }),
  );

  // A sign-in with a provider (Google, Apple, Huawei) hands over what the provider knows (the name, the photo) to fill the form with.
  Places.register(
    firstInfoPrefillPlace,
    PlaceEntry(id: 'profile', feature: 'profile', data: {
      'call': (Map<String, Object?> args) async {
        final thirdParty = args['thirdParty'];
        final prefill = SignInPrefill.from(thirdParty);
        if (prefill != null) di<AddInformationBloc>().add(ThirdPartyEvent(kThirdPartyEntity: prefill));
        return const <String, Object?>{'ok': true};
      },
    }),
  );
}

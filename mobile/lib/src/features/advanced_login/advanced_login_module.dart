import 'package:general/src/core/base/places.dart';
import 'package:general/src/features/advanced_login/advanced_login_strings.dart';
import 'package:general/src/features/advanced_login/advanced_login_assets.dart';
import 'package:flutter/widgets.dart';
import 'package:general/src/core/base/feature_lifecycle.dart';
import 'package:general/src/core/base/feature_module.dart';
import 'package:general/src/core/base/remote_settings_listeners.dart';
import 'package:general/src/core/base/slots.dart';
import 'package:general/src/core/network/dio_factory.dart';
import 'package:general/src/core/services/dependency_injection_service.dart';
import 'package:general/src/core/services/firebase_config_store.dart';
import 'package:general/src/features/advanced_login/account_links_source.dart';
import 'package:general/src/features/advanced_login/social_sign_in_flow.dart';
import 'package:general/src/features/advanced_login/google/data/google_bind_data_source.dart';
import 'package:general/src/features/advanced_login/google/data/google_model.dart';
import 'package:general/src/features/advanced_login/google/data/google_sign_in_factory.dart';
import 'package:general/src/features/advanced_login/google/domain/google_entity.dart';
import 'package:general/src/core/model/my_data_model.dart';
import 'package:general/src/core/network/network_exceptions.dart';
import 'package:general/src/features/advanced_login/google/data/google_sign_in_data_source.dart';
import 'package:general/src/features/advanced_login/google/domain/google_sign_in_uc.dart';
import 'package:get_it/get_it.dart';

/// The key the server's profile answer carries the Google link under (kept by the base as an extra, read here).
const String _googleBindKey = 'google_bind';

/// The `type` the server login route knows Google by.
const String googleLoginMethodId = 'google';

/// True while a Google sign-in is in flight, so the screens that draw the button can show their spinner.
final ValueNotifier<bool> googleSignInLoading = ValueNotifier<bool>(false);

/// The sign-in slot entry: one object for the life of the app. A logout resets the container and registers every module again, so
/// this module registers its entry a second time: the slot keeps the first (the same object) instead of failing its debug assertion.
/// Registering into a container that was NOT reset is an error, as for every module (GetIt refuses a type it already holds).
final LoginMethodEntry googleLoginMethod = LoginMethodEntry(
  id: googleLoginMethodId,
  order: 20,
  feature: 'advanced_login',
  // the server says in `googleLoginEnabled` whether Google is switched on in the panel and has a client id; a server that does not send it counts as open
  available: () => FirebaseConfigStore.instance.payloadValue('googleLoginEnabled') != false,
  iconAsset: AdvancedLoginAssets.google_,
  titleKey: AdvancedLoginStrings.signInWithGoogle,
  oneTap: true,
  loading: googleSignInLoading,
  onTap: (context) => di<SocialSignInFlow<GoogleModel>>().signIn(context),
  iconSize: 30,
  profilePrefill: (answer) => answer is GoogleEntity
      ? ProfilePrefill(name: answer.googleID.displayName, photoUrl: answer.googleID.photoUrl)
      : null,
);

/// The row of the account settings that links a Google account.
final AccountBindEntry googleAccountBind = AccountBindEntry(
  id: googleLoginMethodId,
  order: 20,
  feature: 'advanced_login',
  type: googleLoginMethodId,
  plateOnDark: true,
  titleKey: AdvancedLoginStrings.googleAccount,
  iconAsset: AdvancedLoginAssets.account,
  isBound: () => MyDataModel.getInstance().extras.raw(_googleBindKey) == true,
  bind: (context) async {
    try {
      final message = await di<GoogleBindDataSource>().bind();
      // the account now holds a Google link: the row reads "bound" without waiting for the next profile fetch
      MyDataModel.updateExtras({_googleBindKey: true});
      return AccountBindResult.done(message);
    } catch (error) {
      return AccountBindResult.failed(NetworkExceptions.getErrorMessage(NetworkExceptions.getDioException(error)));
    }
  },
);

/// Google sign-in, which is part of advanced sign-in itself (slug `advanced_login`): the account picker, the server's `google` login, and its button in
/// the base's sign-in slot (a round icon, one tap). It has no routes: the tap signs in and the shared tail goes on.
class AdvancedLoginModule with FeatureLifecycleDefaults implements FeatureModule {
  @override
  void registerDependencies(GetIt di) {
    di.registerLazySingleton(() => GoogleSignInDataSource(dio: di<DioFactory>()));
    di.registerLazySingleton(() => GoogleBindDataSource(dio: di<DioFactory>()));
    di.registerLazySingleton(() => AccountLinksDataSource(dio: di<DioFactory>()));
    di.registerLazySingleton(() => SignInWithGoogleUC(di()));
    di.registerLazySingleton(
      () => SocialSignInFlow<GoogleModel>(
        type: googleLoginMethodId,
        loading: googleSignInLoading,
        signIn: ({required bool isMulti}) => di<SignInWithGoogleUC>()(isMulti: isMulti),
        sessionOf: (answer) => answer.data,
      ),
    );

    // The panel's Google client id reaches the factory from the app settings; the base reads no Google key.
    RemoteSettings.listen(_applyClientId);

    loginMethods.register(googleLoginMethod);
    // "add account" (account switching) offers this sign-in when it is installed
    Places.register(
      'account.add_sign_in',
      PlaceEntry(id: googleLoginMethod.id, data: {
        'call': (Map<String, Object?> args) async =>
            await di<SocialSignInFlow<GoogleModel>>().signInForAddAccount(args['context'] as BuildContext) ?? const <String, Object?>{},
      }),
    );
    accountBindEntries.register(googleAccountBind);
    accountLinksSources.register(advancedLoginAccountLinks);
  }

  static void _applyClientId(Map<String, dynamic> json) => GoogleSignInFactory.applyFromSettings(json['google_client_id']);

  /// Sign-out and account switch: the device's Google session ends with the app's, so the next picker offers every account.
  @override
  Future<void> onSessionEnd() async {
    try {
      final google = GoogleSignInFactory.create();
      await google.signOut();
      google.disconnect();
    } catch (_) {
      // the google_sign_in channel can be unavailable (channel-error / MissingPluginException); ending the session goes on
    }
  }

  @override
  Route<dynamic>? generateRoute(RouteSettings settings) => null;
}

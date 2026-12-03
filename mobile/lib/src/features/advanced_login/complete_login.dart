import 'package:general/src/core/base/first_info_gate.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/index.dart';

/// What every sign-in does once the server has given a session: remember it, then open the app. Email, phone,
/// Google, Apple and Huawei all end here, so none of them can drift. Whether details are still needed first is
/// judged from the user's data (`needs_info`) by the base's first-info gate, not here.
///
/// [thirdParty] (`{data, type}` of the provider's answer) goes to [firstInfoPrefillPlace] before the app opens.
///
/// [freshContainer] rebuilds the dependency container first (a sign-in over an
/// earlier session, as the password forms do); a social sign-in on the intro
/// screen has nothing to clear.
Future<void> completeLogin(
  BuildContext context, {
  required String authToken,
  required String accountId,
  Map<String, Object?>? thirdParty,
  bool freshContainer = false,
}) async {
  Methods.identifyUserForCrashlytics();
  await Methods.saveUserToken(token_: authToken);
  if (freshContainer) {
    const MyDataModel().clearInstance();
    await DependencyInjectionService.reset();
    await DependencyInjectionService.init();
  }
  if (thirdParty != null) {
    await Places.call(firstInfoPrefillPlace, {'thirdParty': thirdParty});
  }
  if (context.mounted) {
    context.pushNamedAndRemoveUntil(Routes.layout);
  }
  await DependencyInjectionService.sessionStarted(accountId);
}

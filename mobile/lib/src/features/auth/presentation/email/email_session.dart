import 'package:general/src/core/index.dart';
import 'package:general/src/features/auth/data/model/login_result_model.dart';

/// Opens the app for an account the email screens just signed in (a login, or
/// a sign-up whose code was confirmed): the same steps the phone login takes.
/// An account that has not filled its details in yet is held by the app's first-entry
/// gate as soon as the layout reads the user (the server says what is missing).
Future<void> completeEmailSession(
  BuildContext context,
  LoginResultModel session,
) async {
  final navigator = Navigator.of(context);
  final token = session.authToken;

  // The token first: the layout fetches the user as soon as it opens, and a request made while the
  // saved token is not in place yet is answered locally (no server call) as unauthorised.
  await Methods.saveUserToken(token_: token);
  const MyDataModel().clearInstance();
  await DependencyInjectionService.reset();
  await DependencyInjectionService.init();
  navigator.pushNamedAndRemoveUntil(Routes.layout, (_) => false);
  await DependencyInjectionService.sessionStarted(session.id.toString());
}

/// What the screens call once an account is signed in. A seam so a test can
/// see the hand-over without opening the whole app.
@visibleForTesting
Future<void> Function(BuildContext, LoginResultModel) emailSessionOpener =
    completeEmailSession;

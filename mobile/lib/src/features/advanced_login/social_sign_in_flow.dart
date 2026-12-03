import 'package:general/src/core/index.dart';
import 'package:general/src/features/advanced_login/complete_login.dart';
import 'package:general/src/features/advanced_login/social_oauth_flow.dart';

/// The tail every sign-in ends in: [completeLogin] in the app.
typedef SessionTail = Future<void> Function(
  BuildContext context, {
  required String authToken,
  required String accountId,
  Map<String, Object?>? thirdParty,
  bool freshContainer,
});

/// What a tap on a one-tap sign-in button (Google, Huawei, Apple) does, the same for every one of them: ask the provider and the
/// server ([signIn]), then hand the session to [completeLogin], the shared tail every sign-in method ends in. "Add account" runs
/// the same sign-in with `isMulti`, opens no session and goes to no screen.
///
/// [onSession] is the shared tail; tests swap it to see what a sign-in hands over.
///
/// [T] is the provider's answer (its account plus the session data); [sessionOf] reads the session out of it.
class SocialSignInFlow<T> {
  SocialSignInFlow({
    required this.type,
    required this.loading,
    required ResultFuture<BaseResponse<T>> Function({required bool isMulti}) signIn,
    required MyDataModel? Function(T answer) sessionOf,
    SessionTail onSession = completeLogin,
    void Function(String message)? onError,
  })  : _signIn = signIn,
        _sessionOf = sessionOf,
        _onSession = onSession,
        _onError = onError ?? _toast;

  /// The `type` the server's login route knows the method by (google, huawei, apple).
  final String type;

  /// True while a sign-in is in flight, so the screens that draw the button can show their spinner.
  final ValueNotifier<bool> loading;

  final ResultFuture<BaseResponse<T>> Function({required bool isMulti}) _signIn;
  final MyDataModel? Function(T answer) _sessionOf;
  final SessionTail _onSession;
  final void Function(String message) _onError;

  static void _toast(String message) => AppToast.error(navKey.currentContext, message);

  /// A sign-in that threw (not a failure the server or the provider answered): the person reads it, translated, and the spinner stops.
  void _fail(Object error) => _onError(NetworkExceptions.getErrorMessage(NetworkExceptions.getDioException(error)));

  Future<void> signIn(BuildContext context) async {
    if (loading.value) return;
    loading.value = true;
    try {
      final result = await _signIn(isMulti: false);
      await result.fold(
        (failure) async {
          _onError(NetworkExceptions.getErrorMessage(failure));
        },
        (success) async {
          final answer = success.data;
          final session = answer == null ? null : _sessionOf(answer);
          AppToast.success(navKey.currentContext, success.message);
          if (session == null || !context.mounted) return;
          await _onSession(
            context,
            authToken: session.authToken ?? '',
            accountId: session.id.toString(),
            thirdParty: {'data': answer, 'type': type},
          );
        },
      );
    } on SocialOAuthCanceled {
      // the person closed the platform page, the platform refused or the state came back forged: nothing to show
    } catch (error) {
      _fail(error);
    } finally {
      loading.value = false;
    }
  }

  /// The new account as `{id, authToken, isFirst}`, or null when the sign-in failed or was cancelled.
  Future<Map<String, Object?>?> signInForAddAccount(BuildContext context) async {
    if (loading.value) return null;
    loading.value = true;
    try {
      final result = await _signIn(isMulti: true);
      return result.fold(
        (failure) {
          _onError(NetworkExceptions.getErrorMessage(failure));
          return null;
        },
        (success) {
          final answer = success.data;
          final account = answer == null ? null : _sessionOf(answer);
          if (account == null || (account.authToken ?? '').isEmpty) return null;
          return <String, Object?>{
            'id': account.id ?? 0,
            'authToken': account.authToken!,
            'isFirst': account.isFirst == true,
          };
        },
      );
    } on SocialOAuthCanceled {
      return null;
    } catch (error) {
      _fail(error);
      return null;
    } finally {
      loading.value = false;
    }
  }
}

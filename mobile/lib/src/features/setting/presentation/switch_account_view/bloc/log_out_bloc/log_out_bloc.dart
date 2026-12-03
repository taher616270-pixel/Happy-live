import 'package:firebase_messaging/firebase_messaging.dart';
import 'package:general/src/core/base/sign_out_hooks.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/setting/domain/use_case/log_out_uc.dart';

part 'log_out_event.dart';

part 'log_out_state.dart';

/// Signing out is immediate and local, like a chat app's: the session ends on this phone and the person is on the welcome screen at
/// once, whatever the network does. The server's end (its token, the device's push registration) is finished afterwards in the
/// background, under one time limit ([serverBudget]) for all of it, with nothing that waits on a screen or on this bloc: a failure
/// that a second try can fix (no network, a timeout, a 5xx) is retried; a refusal is not; when the server could not be reached,
/// this phone's push token is revoked ([revokePushToken]) so the account stops getting its notifications.
class LogOutBloc extends Bloc<BaseLogOutEvent, BaseLogOutState> {
  final LogOutUseCase logOutUseCase;

  /// Ends the local session: Firebase (when there is one) and the container rebuild. Replaced in tests.
  final Future<void> Function() endLocalSession;

  /// Gives up this phone's push token. Replaced in tests.
  final Future<void> Function() revokePushToken;

  /// The session token as it is before the local session is cleared, for the server's end. Replaced in tests.
  final String Function() sessionToken;

  /// Waits between tries of the server sign-out (so at most `retryDelays.length + 1` tries).
  final List<Duration> retryDelays;

  /// The whole server end (tries, waits and the push revoke) never runs longer than this.
  final Duration serverBudget;

  /// The server end of the last sign-out, so a test can wait for it.
  @visibleForTesting
  Future<void>? serverWork;

  bool _signingOut = false;

  LogOutBloc({
    required this.logOutUseCase,
    Future<void> Function()? endLocalSession,
    Future<void> Function()? revokePushToken,
    String Function()? sessionToken,
    this.retryDelays = const [Duration(milliseconds: 500), Duration(milliseconds: 1500)],
    this.serverBudget = const Duration(seconds: 10),
  })  : endLocalSession = endLocalSession ?? _endLocalSession,
        revokePushToken = revokePushToken ?? _revokePushToken,
        sessionToken = sessionToken ?? Methods.getUserToken,
        super(const LogOutInitial()) {
    on<LogOutEvent>((event, emit) async {
      // A second press while the first is still ending the session does nothing.
      if (_signingOut) return;
      _signingOut = true;
      try {
        final token = this.sessionToken();
        // Started before the session is cleared and owned by nobody: it outlives this bloc and the screen.
        final work = _endOnServer(token);
        serverWork = work;
        await this.endLocalSession();
        emit(LogOutSuccess(StringManager.loggedOut.tr()));
      } finally {
        _signingOut = false;
      }
    });
  }

  static bool _canRetry(NetworkExceptions failure) =>
      failure is NoInternetConnection ||
      failure is RequestTimeout ||
      failure is SendTimeout ||
      failure is InternalServerError ||
      failure is ServiceUnavailable;

  /// Never throws and never runs past [serverBudget].
  Future<void> _endOnServer(String token) async {
    var overBudget = false;
    Future<void> work() async {
      // The server was not reached (no network, a timeout, a 5xx that kept coming): its own end never happened.
      // An answer, even a refusal, means it was reached.
      var unreached = false;
      for (var attempt = 0;; attempt++) {
        final failure = (await logOutUseCase(token: token.isEmpty ? null : token)).fold((l) => l, (_) => null);
        unreached = failure != null && _canRetry(failure);
        if (!unreached || overBudget || attempt >= retryDelays.length) break;
        await Future<void>.delayed(retryDelays[attempt]);
      }
      if (unreached && !overBudget) await _revokePush(() => overBudget);
    }

    try {
      await work().timeout(serverBudget, onTimeout: () => overBudget = true);
    } catch (_) {}
  }

  Future<void> _revokePush(bool Function() overBudget) async {
    for (var attempt = 0; attempt < 3 && !overBudget(); attempt++) {
      try {
        await revokePushToken();
        return;
      } catch (_) {
        if (attempt < 2) await Future<void>.delayed(retryDelays.isEmpty ? Duration.zero : retryDelays.first);
      }
    }
  }

  static Future<void> _revokePushToken() => FirebaseMessaging.instance.deleteToken();

  static Future<void> _endLocalSession() async {
    await SignOutHooks.run();
    await DependencyInjectionService.reset();
    await DependencyInjectionService.init();
  }
}

import 'dart:async';
import 'package:flutter_native_splash/flutter_native_splash.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/auth/presentation/splash/config_app/config_app_bloc.dart';
import 'package:general/src/core/base/slots.dart';
import 'package:general/src/core/services/notification/notification_service.dart';

part 'splash_event.dart';
part 'splash_state.dart';

class SplashBloc extends Bloc<SplashEvent, SplashState> {
  SplashBloc() : super(const SplashInitial()) {
    on<SplashNavigationEvent>(_navigationEvent);
  }

  // Events
  void _navigationEvent(
    SplashNavigationEvent event,
    Emitter<SplashState> emit,
  ) async {
    FlutterNativeSplash.remove();
    // Primary token lives in secure storage; this reads the
    // in-memory cache warmed once at boot (SecureTokenStore.warmUp...), so
    // the check stays synchronous like the Hive read it replaces.
    final token = SecureTokenStore.getCachedPrimaryToken();

    final openingScreen = token == null ? const <OpeningScreen>[] : openingScreens.visible();

    final firstRunRoute = pendingFirstRunRoute();
    final isSkippedLanguage = Methods.getLanguageScreen();

    // Navigation is already gated on config (loaded/empty/error) by
    // _listenToConfigAndNavigate in splash_page.dart, so the old blind 3s
    // delay added nothing but wasted launch time. Navigate immediately.
    //
    // A failed config goes straight to the retry screen: opening the layout or the
    // welcome screen first only to replace it a moment later made the screen flash.
    if (di<ConfigAppBloc>().state.requestState.isError) {
      final context = SafeNavigator.context;
      if (context == null) return;
      Navigator.pushNamedAndRemoveUntil(
        context,
        Routes.refreshScreen,
        (route) => false,
      );
      return;
    }

    // Only an opening screen needs its fetch to resolve first. Instead of
    // blocking on an arbitrary delay, wait for them with a SHORT cap (600ms).
    // If they don't resolve in time we default to layout — never block the launch.
    if (token != null && isSkippedLanguage != false && firstRunRoute == null) {
      await _waitForOpeningScreens(openingScreen);
    }

    if (isSkippedLanguage == false) {
      navKey.currentContext?.pushNamedAndRemoveUntil(
        Routes.languageScreen,
        arguments: true,
      );
    } else if (firstRunRoute != null) {
      navKey.currentContext?.pushNamedAndRemoveUntil(firstRunRoute);
    } else {
      // A wiped/corrupted secure storage looks like an ordinary
      // logged-out state (token == null) — this is the one place that tells
      // the difference apart and says so, instead of a silent logout.
      final needsSecurityReauthNotice =
          token == null && SecureTokenStore.consumeSecurityReauthNotice();
      token == null
          ? navKey.currentContext?.pushNamedAndRemoveUntil(
              Routes.welcome,
              arguments: needsSecurityReauthNotice
                  ? const SessionEndNotice(
                      SessionEndReason.securityStorageReset)
                  : null,
            )
          : navKey.currentContext?.pushNamedAndRemoveUntil(
              openingScreen.where((s) => s.hasContent()).firstOrNull?.route ??
                  Routes.layout,
            );
    }
    NotificationService.markAppReady();
  }

  // Wait (max 600ms) for the opening screens to finish preparing so the
  // opening-screen-vs-layout decision is correct. Falls through (defaulting to
  // layout) on timeout or failure: never block the launch.
  Future<void> _waitForOpeningScreens(List<OpeningScreen> screens) async {
    try {
      await Future.wait(screens.map((s) => s.prepare()))
          .timeout(const Duration(milliseconds: 600));
    } catch (_) {
      // Timed out or failed: no opening screen, layout below.
    }
  }
}

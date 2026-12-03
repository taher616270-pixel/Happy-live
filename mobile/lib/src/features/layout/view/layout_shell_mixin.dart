import 'package:general/src/core/base/cache_clearers.dart';
import 'dart:async';

import 'package:general/src/core/index.dart';
import 'package:general/src/core/widgets/update_dialog.dart';
import 'package:general/src/features/auth/presentation/splash/config_app/config_app_bloc.dart';
import 'package:general/src/core/services/dynamic_link_handler.dart';

/// Behaviour shared verbatim by every layout shell (the default `LayoutPage`
/// and any shell a UI variant supplies). It lives here so the shells stay in
/// lockstep.
///
/// Pure extraction — no behaviour change. Mix in AFTER [WidgetsBindingObserver]:
/// `class _State extends State<X> with WidgetsBindingObserver, LayoutShellMixin<X>`.
mixin LayoutShellMixin<T extends StatefulWidget>
    on State<T>, WidgetsBindingObserver {
  /// Shows the force/optional update dialog when the backend reports the app is
  /// not on the latest version.
  void checkForUpdate() {
    final configState = di<ConfigAppBloc>().state;
    if (configState.requestState.isLoaded &&
        configState.config?.isLastVersion != true) {
      ForceUpdateDialog.show(
        context,
        isForce: configState.config?.isForce ?? false,
        notice: configState.config?.updateNotice,
      );
    }
  }

  /// Incoming deep links (a code, a profile, content) are owned by
  /// the layout shell: it mounts only after login, so a link that cold-started
  /// the app is replayed by the plugin as soon as we subscribe — i.e. once
  /// there is both a navigator and a session. Subscribing here, in the shared
  /// mixin, instead of in one shell means every UI variant listens, so every link
  /// the app itself generates opens the right tab.
  ///
  /// Runs after the first frame. Both shells reach this through their own
  /// `super.initState()`.
  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!mounted) return;
      DynamicLinkHandler.instance.initialize();
    });
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.paused) {
      unawaited(CacheClearers.evictExpired());
    }
  }

  @override
  void dispose() {
    DynamicLinkHandler.instance.dispose();
    WidgetsBinding.instance.removeObserver(this);
    super.dispose();
  }
}

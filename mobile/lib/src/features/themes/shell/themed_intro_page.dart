import 'package:general/src/core/index.dart';
import 'package:general/src/core/utils/login_video_store.dart';
import 'package:general/src/features/auth/presentation/welcome/view/login_video_background.dart';
import 'package:general/src/core/widgets/update_dialog.dart';
import 'package:general/src/core/base/slots.dart';
import 'package:general/src/features/auth/presentation/guest_help/login_footer.dart';
import 'package:general/src/features/auth/presentation/session_end_dialog.dart';
import 'package:general/src/features/auth/presentation/splash/config_app/config_app_bloc.dart';
import 'package:general/src/features/themes/themes_assets.dart';

/// Everything a UI variant is allowed to change about the signed-out intro.
///
/// A variant is a DESCRIPTION, not a page. The screen itself — the session-end
/// single-session notice, the force-update listener, the sign-in methods drawn
/// from the `loginMethods` slot, the language and support buttons, and the terms
/// links —
/// is identical for every variant and is written once, in [ThemedIntroPage].
/// Adding an auth provider is therefore a single edit that every variant picks
/// up, and a new variant is a new [ThemeIntroSpec] with no new page.
@immutable
class ThemeIntroSpec {
  const ThemeIntroSpec({
    required this.termsColor,
    required this.termsUnderlineColor,
    required this.wrap,
    required this.buildCta,
    required this.buildCircleButton,
    this.scaffoldBackgroundColor,
  });

  final Color termsColor;
  final Color termsUnderlineColor;

  /// The backdrop the content is placed on. asri returns its animated
  /// gradient + emoji layer around the child; zujaji paints nothing and hands
  /// the child straight back.
  final Widget Function(Widget content) wrap;

  /// Passed straight to [Scaffold.backgroundColor]. `null` means "leave it to
  /// the ThemeData", which is what a page that omitted the argument did.
  final Color? scaffoldBackgroundColor;

  /// The primary (Google) sign-in button.
  final Widget Function({
    required BuildContext context,
    required String icon,
    required String label,
    required bool isLoading,
    required VoidCallback onTap,
    bool tintIcon,
  })
  buildCta;

  /// The secondary round buttons — phone, Apple, Huawei.
  final Widget Function({
    required String icon,
    required bool isLoading,
    required VoidCallback onTap,
  })
  buildCircleButton;
}

/// The signed-out intro of every themed UI variant, arranged by [spec].
class ThemedIntroPage extends StatefulWidget {
  const ThemedIntroPage({super.key, required this.spec, this.notice});

  final ThemeIntroSpec spec;
  final SessionEndNotice? notice;

  @override
  State<ThemedIntroPage> createState() => _ThemedIntroPageState();
}

class _ThemedIntroPageState extends State<ThemedIntroPage> {
  // True while the panel's login video plays: it replaces the variant's backdrop.
  final ValueNotifier<bool> _videoReady = ValueNotifier(false);

  @override
  void dispose() {
    _videoReady.dispose();
    super.dispose();
  }

  @override
  void initState() {
    super.initState();
    LoginVideoStore.restore();

    final notice = widget.notice;
    if (notice != null) {
      Future.delayed(const Duration(milliseconds: 800), () {
        if (mounted) showSessionEndDialog(context, notice);
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final spec = widget.spec;
    final compact = visibleLoginMethods(compactOnly: true);

    return BlocListener<ConfigAppBloc, ConfigAppState>(
      bloc: di<ConfigAppBloc>(),
      listener: (context, state) {
        if (state.requestState.isLoaded) {
          if (state.config?.isLastVersion != true) {
            ForceUpdateDialog.show(
              context,
              isForce: state.config?.isForce ?? false,
              notice: state.config?.updateNotice,
            );
          }
        }
      },
      child: Scaffold(
        backgroundColor: spec.scaffoldBackgroundColor,
        body: _withVideo(
          spec,
          SafeArea(
            child: Column(
              children: [
                16.hBox,

                const Spacer(flex: 2),

                // ─── Auth Buttons ────────────────
                Expanded(
                  flex: 2,
                  child: Padding(
                    padding: EdgeInsets.symmetric(horizontal: AppSpace.xxxl.w),
                    child: Column(
                      mainAxisAlignment: MainAxisAlignment.center,
                      children: [
                        // Email and password: the base's way in (the primary CTA)
                        spec.buildCta(
                          context: context,
                          icon: ThemesAssets.email,
                          label: StringManager.signInWithEmail,
                          isLoading: false,
                          onTap:
                              () => context.pushNamedRoute(Routes.emailLogin),
                        ),
                        15.hBox,
                        // Methods that open their own screen (phone): full buttons.
                        for (final m in visibleLoginMethods().where(
                          (e) => !e.oneTap,
                        )) ...[15.hBox, _methodCta(spec, m)],
                        // One-tap methods (Google, Apple, Huawei): round icons.
                        if (compact.isNotEmpty) ...[
                          30.hBox,
                          Row(
                            mainAxisAlignment: MainAxisAlignment.center,
                            children: [
                              for (var i = 0; i < compact.length; i++) ...[
                                if (i > 0) 24.wBox,
                                _methodCircle(spec, compact[i]),
                              ],
                            ],
                          ),
                        ],
                      ],
                    ),
                  ),
                ),

                // ─── Terms & Privacy ─────────────
                Padding(
                  padding: EdgeInsets.only(bottom: AppSpace.lg.h),
                  child: LoginLegalLinks(
                    fontSize: 12,
                    textColor: spec.termsColor,
                    underlineColor: spec.termsUnderlineColor,
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }

  Widget _methodCta(ThemeIntroSpec spec, LoginMethodEntry m) {
    Widget button(bool loading) => spec.buildCta(
      context: context,
      icon: m.iconAsset,
      tintIcon: m.tintIcon,
      label: m.titleKey.tr(),
      isLoading: loading,
      onTap: () => m.onTap(context),
    );
    return _withLoading(m, button);
  }

  Widget _methodCircle(ThemeIntroSpec spec, LoginMethodEntry m) {
    return _withLoading(
      m,
      (loading) => spec.buildCircleButton(
        icon: m.iconAsset,
        isLoading: loading,
        onTap: () => m.onTap(context),
      ),
    );
  }

  Widget _withLoading(LoginMethodEntry m, Widget Function(bool) build) {
    final loading = m.loading;
    if (loading == null) return build(false);
    return ValueListenableBuilder<bool>(
      valueListenable: loading,
      builder: (_, value, __) => build(value),
    );
  }

  /// The video sits under the content; once it plays the variant's own backdrop
  /// (gradient + emoji) is dropped, and when it cannot play nothing changes.
  Widget _withVideo(ThemeIntroSpec spec, Widget content) {
    return Stack(
      fit: StackFit.expand,
      children: [
        Positioned.fill(
          child: LoginVideoBackground(
            onReadyChanged: (ready) => _videoReady.value = ready,
          ),
        ),
        ValueListenableBuilder<bool>(
          valueListenable: _videoReady,
          builder: (context, ready, _) => ready ? content : spec.wrap(content),
        ),
      ],
    );
  }
}

import 'dart:ui' show ImageFilter;
import 'package:general/src/core/index.dart';
import 'package:general/src/core/base/place_view.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/base/slots.dart';
import 'package:general/src/core/services/firebase_config_store.dart';
import 'package:general/src/features/auth/presentation/guest_help/login_footer.dart';
import 'package:general/src/features/auth/presentation/welcome/view/welcome_backdrop.dart';
import 'package:general/src/features/auth/presentation/session_end_dialog.dart';
import 'package:general/src/core/widgets/update_dialog.dart';
import 'package:general/src/features/auth/presentation/splash/config_app/config_app_bloc.dart';
import 'package:general/src/core/utils/login_video_store.dart';
import 'package:general/src/features/auth/presentation/welcome/view/login_video_background.dart';

/// How the card and its surroundings look, for one of the four cases: dark or light
/// look, with or without the panel's video. Every colour is a palette role.
///
/// Over a video the card is ALWAYS the dark treatment, in either look: the video's
/// content is not ours, and a white card over it is not guaranteed to read.
class WelcomeStyle {
  WelcomeStyle({required this.hasVideo})
    : look = ColorManager.palette,
      dark = hasVideo || ColorManager.palette.isDark,
      palette =
          (hasVideo || ColorManager.palette.isDark)
              ? AppPalette.defaultDark
              : ColorManager.palette;

  final bool hasVideo;

  /// The look the app is in (what the rest of the app is drawn with).
  final AppPalette look;

  /// Whether the card is drawn with the dark treatment.
  final bool dark;

  /// The palette the card is drawn from: the one fixed dark palette for the dark
  /// treatment, the current light palette otherwise.
  final AppPalette palette;

  Color get ink => palette.background;

  Color get cardColor =>
      dark ? ink.withValues(alpha: 0.55) : palette.card.withValues(alpha: 0.78);

  Color get cardBorder =>
      dark
          ? AppRole.onDark.withValues(alpha: 0.13)
          : palette.textPrimary.withValues(alpha: 0.13);

  List<BoxShadow> get cardShadow =>
      dark
          ? const []
          : [
            BoxShadow(
              color: palette.textPrimary.withValues(alpha: 0.08),
              blurRadius: 24,
              offset: const Offset(0, 8),
            ),
          ];

  Color get divider =>
      dark
          ? AppRole.onDark.withValues(alpha: 0.14)
          : palette.textPrimary.withValues(alpha: 0.12);

  Color get termsText =>
      dark
          ? Color.lerp(palette.textSecondary, palette.textPrimary, 0.5)!
          : palette.textSecondary;

  Color get linkText =>
      dark ? palette.textPrimary : (palette.accentSecondary ?? palette.primary);

  /// Language and support icons.
  Color get icon => palette.textPrimary;

  /// Scrim over a playing video: lighter in the light look, with a dark ramp under
  /// the card so it keeps reading.
  double get videoScrim => look.isDark ? 0.45 : 0.35;

  Brightness get statusBarIcons => dark ? Brightness.light : Brightness.dark;
}

class WelcomePage extends StatefulWidget {
  final SessionEndNotice? notice;
  const WelcomePage({super.key, this.notice});

  @override
  State<WelcomePage> createState() => _WelcomePageState();
}

class _WelcomePageState extends State<WelcomePage> {
  // True while the panel's login video is playing.
  final ValueNotifier<bool> _videoReady = ValueNotifier(false);

  @override
  void initState() {
    super.initState();
    LoginVideoStore.restore();

    final notice = widget.notice;
    if (notice != null) {
      Future.delayed(const Duration(milliseconds: 800), () {
        if (!mounted) return;
        showSessionEndDialog(context, notice);
      });
    }
  }

  @override
  void dispose() {
    _videoReady.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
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
        backgroundColor:
            ColorManager.palette.isDark
                ? AppPalette.defaultDark.background
                : ColorManager.palette.background,
        // The video widget is a fixed child of this stack, so it keeps its player
        // while everything that depends on whether it plays rebuilds around it.
        body: Stack(
          fit: StackFit.expand,
          children: [
            _withStyle((style) => _backdrop(style), whenVideo: false),
            Positioned.fill(
              child: LoginVideoBackground(
                onReadyChanged: (ready) => _videoReady.value = ready,
              ),
            ),
            _withStyle((style) => _videoVeil(style), whenVideo: true),
            Positioned.fill(
              child: SafeArea(
                // The card sits at the bottom; the video or backdrop owns the rest.
                child: Align(
                  alignment: Alignment.bottomCenter,
                  child: Padding(
                    padding: EdgeInsets.only(bottom: AppSpace.xxl.h),
                    child: _withStyle((style) => _card(context, style)),
                  ),
                ),
              ),
            ),
            PositionedDirectional(
              top: 0,
              end: 4,
              child: SafeArea(
                child: _withStyle(
                  (style) => PlaceView(welcomeSupportPlace,
                      args: {'color': style.icon}),
                ),
              ),
            ),
            PositionedDirectional(
              top: 0,
              start: 4,
              child: SafeArea(
                child: _withStyle(
                  (style) => LoginLanguageButton(color: style.icon),
                ),
              ),
            ),
            // The status bar icons follow the treatment in use.
            Positioned.fill(
              child: IgnorePointer(
                child: _withStyle(
                  (style) => AnnotatedRegion<SystemUiOverlayStyle>(
                    value: SystemUiOverlayStyle(
                      statusBarColor: ColorManager.transparent,
                      statusBarIconBrightness: style.statusBarIcons,
                      statusBarBrightness:
                          style.statusBarIcons == Brightness.light
                              ? Brightness.dark
                              : Brightness.light,
                    ),
                    child: const SizedBox.expand(),
                  ),
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }

  /// Rebuilds [build] with the current style. With [whenVideo] set, the slot
  /// is empty unless the video does (true) or does not (false) play.
  Widget _withStyle(
    Widget Function(WelcomeStyle style) build, {
    bool? whenVideo,
  }) {
    return ValueListenableBuilder<bool>(
      valueListenable: _videoReady,
      builder: (context, videoReady, _) {
        if (whenVideo != null && whenVideo != videoReady) {
          return const SizedBox.shrink();
        }
        return build(WelcomeStyle(hasVideo: videoReady));
      },
    );
  }

  Widget _backdrop(WelcomeStyle style) {
    final p = style.palette;
    return WelcomeBackdrop(
      glowColors: welcomeGlowColors,
      gradient:
          style.dark
              ? [themedWelcomeInk, welcomeDeep]
              : [
                p.background,
                Color.lerp(p.background, p.accentTertiary ?? p.primary, 0.12)!,
              ],
      glowAlpha: style.dark ? 0.26 : 0.14,
      child: const SizedBox.shrink(),
    );
  }

  Widget _videoVeil(WelcomeStyle style) => Positioned.fill(
    child: Stack(
      children: [
        Positioned.fill(
          child: ColoredBox(
            color: style.ink.withValues(alpha: style.videoScrim),
          ),
        ),
        // Light look: a dark ramp under the card, 40% of the screen high.
        if (!style.look.isDark)
          Positioned(
            left: 0,
            right: 0,
            bottom: 0,
            height: MediaQuery.sizeOf(context).height * 0.4,
            child: DecoratedBox(
              decoration: BoxDecoration(
                gradient: LinearGradient(
                  begin: Alignment.topCenter,
                  end: Alignment.bottomCenter,
                  colors: [
                    ColorManager.transparent,
                    style.ink.withValues(alpha: 0.55),
                  ],
                ),
              ),
            ),
          ),
      ],
    ),
  );

  Widget _card(BuildContext context, WelcomeStyle style) {
    return Padding(
      padding: context.paddingSymmetric(horizontal: 17.5),
      child: DecoratedBox(
        decoration: BoxDecoration(
          borderRadius: BorderRadius.circular(AppRadius.xl.r),
          boxShadow: style.cardShadow,
        ),
        child: ClipRRect(
          borderRadius: BorderRadius.circular(AppRadius.xl.r),
          child: BackdropFilter(
            filter: ImageFilter.blur(sigmaX: 20, sigmaY: 20),
            child: Container(
              padding: context.paddingOnly(
                start: 20,
                end: 20,
                bottom: AppSpace.xxl,
                top: AppSpace.xxl,
              ),
              decoration: BoxDecoration(
                color: style.cardColor,
                borderRadius: BorderRadius.circular(AppRadius.xl.r),
                border: Border.all(color: style.cardBorder),
              ),
              child: Column(
                mainAxisSize: MainAxisSize.min,
                children: [
                  _ghostButton(
                    style: style,
                    iconData: Icons.mail_outline_rounded,
                    label: StringManager.signInWithEmail.tr(),
                    onTap: () => context.pushNamedRoute(Routes.emailLogin),
                  ),
                  if (FirebaseConfigStore.instance.emailRegisterEnabled)
                    Padding(
                      padding: EdgeInsets.only(top: AppSpace.lg.h),
                      child: AppButton(
                        label: StringManager.createNewAccount.tr(),
                        variant: AppButtonVariant.primary,
                        size: AppButtonSize.lg,
                        leading: Icon(Icons.person_add_alt_1_rounded, size: 24.h),
                        onPressed: () => context.pushNamedRoute(Routes.emailRegister),
                      ),
                    ),
                  for (final m in visibleLoginMethods())
                    Padding(
                      padding: EdgeInsets.only(top: AppSpace.lg.h),
                      child: _methodButton(m, style),
                    ),
                  LoginLegalLinks(
                    above: Column(
                      children: [
                        AppSpace.xxxl.hBox,
                        AppDivider(color: style.divider, thickness: 1.25),
                        AppSpace.xxxl.hBox,
                      ],
                    ),
                    textColor: style.termsText,
                    underlineColor: style.linkText,
                    linkColor: style.linkText,
                  ),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }

  Widget _methodButton(LoginMethodEntry m, WelcomeStyle style) {
    Widget button(bool loading) => _ghostButton(
      style: style,
      icon: m.iconAsset,
      tintIcon: m.tintIcon,
      label: m.titleKey.tr(),
      size: m.iconSize,
      isLoading: loading,
      onTap: () => m.onTap(context),
    );
    final loading = m.loading;
    if (loading == null) return button(false);
    return ValueListenableBuilder<bool>(
      valueListenable: loading,
      builder: (_, value, __) => button(value),
    );
  }

  Widget _ghostButton({
    required WelcomeStyle style,
    String icon = '',
    IconData? iconData,
    required String label,
    required VoidCallback onTap,
    double? size,
    bool isLoading = false,
    bool tintIcon = false,
  }) {
    return AppButton(
      label: label,
      variant: AppButtonVariant.secondary,
      size: AppButtonSize.lg,
      isLoading: isLoading,
      onPressed: onTap,
      leading: iconData != null
          ? Icon(iconData, size: 24.h)
          : Image.asset(
              icon,
              height: (size ?? 24).h,
              width: (size ?? 24).h,
              color: tintIcon ? ColorManager.textPrimary : null,
            ),
    );
  }
}

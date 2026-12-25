import 'package:general/src/core/base/app_shell.dart';
import 'dart:io';
import 'dart:ui' show PointerDeviceKind;
import 'package:general/src/core/index.dart';
import 'package:general/src/core/base/cache_clearers.dart';
import 'package:general/src/core/utils/app_lifecycle_signal.dart';
import 'package:general/src/core/utils/offline_reporter.dart';
import 'package:general/src/core/utils/presence_heartbeat.dart';
import 'package:general/src/core/services/connectivity_service.dart';
import 'package:general/src/core/widgets/body_theme_background.dart';
import 'package:general/src/core/base/slots.dart';
import 'package:general/src/core/base/localization_delegates.dart';
import 'package:general/src/core/widgets/overlay_strip_host.dart';
import 'package:general/src/core/widgets/connection_bar.dart';

/// A debug build opens this route instead of the splash (--dart-define=DEV_ROUTE=/dev/...): a way to a screen
/// that is not part of the app flow. Release builds ignore it.
const String _devRoute = String.fromEnvironment('DEV_ROUTE');

class AppGoApp extends StatefulWidget {
  const AppGoApp._internal();

  static const AppGoApp _instance = AppGoApp._internal();

  factory AppGoApp() => _instance;

  @override
  State<AppGoApp> createState() => _AppGoAppState();
}

class _AppGoAppState extends State<AppGoApp> with WidgetsBindingObserver {
  final ConnectivityService _connectivityService = ConnectivityService();

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
    _connectivityService.init();
    Methods.identifyUserForCrashlytics();
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    _connectivityService.dispose();
    super.dispose();
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    super.didChangeAppLifecycleState(state);
    AppLifecycleSignal.update(state);
    OfflineReporter.onLifecycle(state);
    PresenceHeartbeat.onLifecycle(state);
  }

  @override
  void didHaveMemoryPressure() {
    CacheClearers.trimMemory();
    PaintingBinding.instance.imageCache.clear();
    PaintingBinding.instance.imageCache.clearLiveImages();
  }

  @override
  void didChangeMetrics() {
    // The design size below follows the window's aspect, so a resize re-derives it.
    if (mounted) setState(() {});
  }

  /// The portrait design (400x900) the packages are drawn at. On a window much wider than that aspect (a desktop
  /// browser, 1920x959 in the live view) a fixed 400 width makes the width scale 4.8 while the height scale stays
  /// 1.07: every .w width, icon and avatar balloons 4.8x inside .h heights that barely grow, so fixed-height
  /// pieces clip their own contents (the room owner capsule is 50.h tall around a 40.w picture and the name/UID
  /// lines, clipBehavior hardEdge; the message box is 44.h around an iconSm.w icon and 14.sp text). Widening the
  /// design width on such windows keeps the two scales equal, so the design keeps its proportions at any window
  /// size. Phone-shaped windows keep the design exactly as drawn.
  Size get _designSize {
    final views = WidgetsBinding.instance.platformDispatcher.views;
    if (views.isEmpty) return const Size(400, 900);
    final view = views.first;
    if (view.devicePixelRatio <= 0) return const Size(400, 900);
    final size = view.physicalSize / view.devicePixelRatio;
    if (size.height <= 0 || size.width / size.height <= 400 / 900 * 1.15) {
      return const Size(400, 900);
    }
    return Size(size.width * 900 / size.height, 900);
  }

  @override
  Widget build(BuildContext context) {
    return ScreenUtilInit(
      designSize: _designSize,
      minTextAdapt: true,
      // minTextAdapt alone does not govern .sp: the default fontSizeResolver is FontSizeResolvers.width, so text
      // followed the width scale (12.sp name at 4.8x) whatever minTextAdapt said. Radius is the smaller scale.
      fontSizeResolver: FontSizeResolvers.radius,
      splitScreenMode: true,
      ensureScreenSize: true,
      useInheritedMediaQuery: true,
      enableScaleText: () => true,
      builder:
          (context, _) => AppLook(
            builder:
                (context, look) => AnnotatedRegion<SystemUiOverlayStyle>(
                  value: look.overlay,
                  child: MaterialApp(
                    debugShowCheckedModeBanner: false,
                    navigatorKey: navKey,
                    navigatorObservers: [navigatorObserver],
                    localizationsDelegates:
                        context.localizationDelegates
                          ..addAll([for (final d in appLocalizationDelegates.visible()) ...d.delegates]),
                    supportedLocales: context.supportedLocales,
                    locale: context.locale,
                    theme: look.theme,
                    darkTheme: look.theme,
                    themeMode: look.themeMode,
                    initialRoute: kDebugMode && _devRoute.isNotEmpty ? _devRoute : Routes.splash,
                    // A nested name (/dev/x) would push /, /dev and /dev/x one after the other: a debug dev route opens alone.
                    onGenerateInitialRoutes: kDebugMode && _devRoute.isNotEmpty
                        ? (_) => [RouteGenerator.onGenerateRoute(const RouteSettings(name: _devRoute)) ?? RouteGenerator.onGenerateRoute(const RouteSettings(name: Routes.splash))!]
                        : null,
                    onGenerateRoute: RouteGenerator.onGenerateRoute,
                    // Mouse/trackpad drag too: on web the date wheel and lists
                    // otherwise ignore a mouse drag entirely.
                    scrollBehavior: const MaterialScrollBehavior().copyWith(
                      overscroll: false,
                      dragDevices: {
                        PointerDeviceKind.touch,
                        PointerDeviceKind.mouse,
                        PointerDeviceKind.trackpad,
                        PointerDeviceKind.stylus,
                      },
                    ),
                    builder:
                        (_, child) => wrapAppRoot(
                          Overlay(
                            initialEntries: [
                              OverlayEntry(
                                builder: (_) => _MainLayout(child: child),
                              ),
                            ],
                          ),
                        ),
                  ),
                ),
          ),
    );
  }
}

class _MainLayout extends StatelessWidget {
  final Widget? child;

  const _MainLayout({required this.child});

  @override
  Widget build(BuildContext context) {
    return SafeArea(
      bottom: !kIsWeb && !Platform.isIOS,
      top: false,
      child: ListenableBuilder(
        listenable: Listenable.merge([
          ConstantsManager.bodyThemeNotifier,
          ConstantsManager.colorsNotifier,
        ]),
        builder: (context, _) {
          // Central gate (not the raw Hive flag): only a real image/gradient
          // panel design overrides the theme's own look; a flat-color row does not.
          // Either source turns the pages transparent and hands the
          // background to the root layer; [BodyThemeBackground] picks which of
          // the two actually paints.
          final isBodyThemeEnabled =
              ColorManager.hasBodyThemeDesign;

          Widget content = _buildMainContent(context);

          if (isBodyThemeEnabled) {
            // Panel-driven text color. ColorManager.textPrimary already falls
            // back to the adaptive white(dark)/black(light) default when no
            // panel override is set; a panel override wins over that default.
            final textColor = ColorManager.textPrimary;
            final currentTheme = Theme.of(context);

            content = Theme(
              data: currentTheme.copyWith(
                scaffoldBackgroundColor: ColorManager.transparent,
                appBarTheme: const AppBarTheme(
                  backgroundColor: ColorManager.transparent,
                  surfaceTintColor: ColorManager.transparent,
                ),
                textTheme: currentTheme.textTheme.apply(
                  bodyColor: textColor,
                  displayColor: textColor,
                ),
              ),
              child: Stack(
                children: [
                  const Positioned.fill(child: BodyThemeBackground()),
                  content,
                ],
              ),
            );
          }

          return content;
        },
      ),
    );
  }

  Widget _buildMainContent(BuildContext context) {
    return Container(
      color: ColorManager.transparent,
      // The offline strip takes its own row above the screens (it never covers a header).
      child: ConnectionBarShell(
        // The app-wide layer a feature installed (the strip + floating windows); without one the strip alone is drawn.
        child: AppShellLayer.builder?.call(child) ?? OverlayStripHost(child: child),
      ),
    );
  }
}

class NavObserver extends RouteObserver<ModalRoute<dynamic>> {
  /// The visible route's name as a [ValueNotifier] so listeners (the banner
  /// gate) re-evaluate on every navigation. Seeded with the initial route —
  /// before the first didPush the splash IS the visible route, not `null`.
  static final ValueNotifier<String?> currentRoute = ValueNotifier<String?>(
    Routes.splash,
  );
  bool isDialogShowing = false;

  @override
  void didPush(Route route, Route? previousRoute) {
    currentRoute.value = route.settings.name;
    if (route is PopupRoute) isDialogShowing = true;
    super.didPush(route, previousRoute);
  }

  @override
  void didPop(Route route, Route? previousRoute) {
    currentRoute.value = previousRoute?.settings.name;
    if (route is PopupRoute) isDialogShowing = false;
    super.didPop(route, previousRoute);
  }

  @override
  void didReplace({Route? newRoute, Route? oldRoute}) {
    currentRoute.value = newRoute?.settings.name;
    super.didReplace(newRoute: newRoute, oldRoute: oldRoute);
  }

  @override
  void didRemove(Route route, Route? previousRoute) {
    // Only when the VISIBLE route is removed does the one below become
    // current — pushNamedAndRemoveUntil removes covered routes after the new
    // top is pushed, and those must not clobber it.
    if (currentRoute.value == route.settings.name) {
      currentRoute.value = previousRoute?.settings.name;
    }
    super.didRemove(route, previousRoute);
  }
}

import 'package:general/src/core/services/auth_service.dart';
import 'package:general/src/core/base/cache_clearers.dart';
import 'package:general/src/core/base/known_errors.dart';
import 'package:general/src/core/base/uncaught_errors.dart';
import 'dart:async';
import 'dart:io';
import 'package:firebase_core/firebase_core.dart';
import 'package:firebase_crashlytics/firebase_crashlytics.dart';
import 'package:flutter_native_splash/flutter_native_splash.dart';
// ignore: depend_on_referenced_packages
import 'package:package_info_plus/package_info_plus.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/services/firebase_config_store.dart';
import 'package:general/src/core/cache/cache_version.dart';
import 'package:general/src/core/app_settings/remote_app_config.dart';
import 'package:general/src/core/services/notification/notification_service.dart';
import 'package:general/src/app_modules.dart';
import 'package:general/src/core/base/app_hooks.dart';
import 'package:general/src/features/auth/presentation/splash/colors_bloc/colors_bloc.dart';

final GlobalKey<NavigatorState> navKey = GlobalKey<NavigatorState>();
final NavObserver navigatorObserver = NavObserver();

/// True once Firebase.initializeApp succeeded. An app with no
/// panel config AND no bundled google-services.json boots with Firebase fully
/// absent — every Crashlytics call must be guarded by this flag, otherwise the
/// guard itself throws and the splash never comes down.
bool firebaseReady = false;

/// Crashlytics has no web implementation: on web every Crashlytics call is
/// skipped (Firebase core/messaging still run). Native is unchanged.
bool get crashlyticsReady => firebaseReady && !kIsWeb;

Future<void> main() async {
  runZonedGuarded<Future<void>>(() async {
    WidgetsBinding widgetsBinding = WidgetsFlutterBinding.ensureInitialized();
    if (!kIsWeb) FlutterNativeSplash.preserve(widgetsBinding: widgetsBinding);

    // Cap the in-memory decoded-image cache (default is 100MB/1000 imgs).
    // Pairs with display-size decoding in CacheImageWidget to bound RAM.
    PaintingBinding.instance.imageCache.maximumSizeBytes = 100 << 20; // 100 MB

    try {
      Methods.printLog("⏳ Starting initialization...");

      // Runtime Firebase identity (ONE source of truth): fetch the
      // app's FirebaseOptions from the panel BEFORE Firebase.initializeApp.
      // Bounded (~10s) so a slow backend can't hang the splash; persisted by the
      // storage so the next cold start works offline. The Dart layer is fully
      // panel-driven; no identity is hardcoded. FCM HYBRID: when no runtime config resolves, we initialize
      // WITHOUT options so the native google-services.json / GoogleService-Info.plist
      // still drives the FCM background isolate + native token registration.
      final FirebaseOptions? runtimeFirebaseOptions = kIsWeb
          ? null
          : await FirebaseConfigStore.instance.load().timeout(
              const Duration(seconds: 10),
              onTimeout: () => null,
            );

      await Future.wait([
        _initFirebase(runtimeFirebaseOptions),
        EasyLocalization.ensureInitialized(),
        Hive.initFlutter(),
        SystemChrome.setPreferredOrientations(
          [DeviceOrientation.portraitUp],
        ),
      ]);
      Methods.printLog(
          "✅ Phase 1 complete (Firebase, Localization, Hive, Orientation)");

      // Disable Crashlytics collection in debug, enable it in production.
      // Just a flag, it does not block the first frame: run it without await off the critical path.
      if (crashlyticsReady) {
        unawaited(FirebaseCrashlytics.instance
            .setCrashlyticsCollectionEnabled(!kDebugMode));
      }

      // Unify the version number: read the build's real versionCode (prevents force-update mix-ups).
      // Plain metadata (version/name), does not block the first frame: read it without await.
      unawaited(PackageInfo.fromPlatform().then((pkg) {
        final code = int.tryParse(pkg.buildNumber);
        if (code != null && code > 0) ConstantsManager.appVersionCode = code;
        // The versionName (e.g. "1.0.17") for display in the admin; internal comparison stays on the code.
        if (pkg.version.isNotEmpty) ConstantsManager.appVersionName = pkg.version;
        // The displayed app name (native label) is a fallback only: if the panel title
        // (cached or fresh from /config/settings) is already applied, the native
        // label must never overwrite it - that was the race that made the name flip between languages.
        if (pkg.appName.trim().isNotEmpty &&
            !RemoteAppConfig.panelTitleApplied) {
          ConstantsManager.appDisplayName = pkg.appName.trim();
        }
      }).catchError((swallowedError, swallowedStack) { logSwallowed(swallowedError, swallowedStack, 'main.packageInfo'); }));

      // Setup Crashlytics error tracking (depends on Firebase)
      FlutterError.onError = (FlutterErrorDetails details) {
        if (KnownErrors.isQuietStack(details.stack)) {
          Methods.printLog('⚠️ Snoozing package error: ${details.summary}');
          return; // Skip Crashlytics
        }
        if (!crashlyticsReady) {
          FlutterError.presentError(details);
          return;
        }
        FirebaseCrashlytics.instance.recordFlutterFatalError(details);
      };

      PlatformDispatcher.instance.onError =
          (error, stack) => UncaughtErrors.platform(error, stack, firebaseReady: crashlyticsReady);
      Methods.printLog("✅ Crashlytics ready");

      // Phase 2: DI, Hive boxes, and local path in parallel
      await Future.wait([
        DependencyInjectionService.init(),
        _openHiveBoxes(),
        if (!kIsWeb)
          Methods.getLocalPath().then((localPath) {
            if (Platform.isIOS) {
              EndPoints.iosPath = localPath;
            } else {
              EndPoints.androidPath = localPath;
            }
            Methods.printLog("📂 Local path initialized: $localPath");
          }),
      ]);
      Methods.printLog("✅ Phase 2 complete (DI, Hive boxes, local path)");

      // The app holds no colour of its own: these are the last panel answer kept on the phone, and the only colours there are until
      // the panel answers. A phone with none (or a damaged cache) waits behind AppBoot below, before any screen paints with a role.
      // Right after the boxes open so nothing later in this block can leave a phone that has them without them.
      PanelColors.restoreCached();
      // A browser must never wait for a panel answer before it can paint.
      // These two neutral seed colours let PanelColors fill the remaining roles;
      // the real panel palette replaces them asynchronously after the first frame.
      if (kIsWeb && !PanelColors.isLoaded) {
        PanelColors.install({
          'version': 'web-fallback',
          'light': {'background': '#F5F6FA', 'text': '#202431'},
          'dark': {'background': '#171923', 'text': '#F5F6FA'},
        });
      }

      // Same for the primary session token, PLUS warms the
      // in-memory cache every hot-path reader (Dio, AuthService, SplashBloc)
      // depends on — must happen before the first frame / first request.
      await SecureTokenStore.migratePrimaryTokenFromHiveIfNeeded();

      // Resolve the language before the first frame: an explicit user choice
      // wins forever, otherwise we follow the device. Depends on the Hive boxes
      // opened in Phase 2, so it cannot move earlier.
      await AppLanguage.initialise();
      AppLanguage.refreshLocales();
      registerBaseCacheClearers();
      await CacheVersion.apply();
      await AppThemeMode.initialise();
      DioFactory().updateLanguageHeader(AppLanguage.code);
      Methods.printLog(
          "🌐 Language: ${AppLanguage.code} (explicit: ${AppLanguage.isExplicit})");

      // The brand from the panel cache: must run after the Hive boxes open and before the first frame, so
      // the header opens with the final name instead of starting with the native label and
      // switching once /config/settings lands.
      RemoteAppConfig.applyCachedAppTitle();
      // The storage base from the panel cache: must run before any asset prefetch (the app-check
      // response can arrive before /config/settings): an empty base turns every relative path
      // into a dead one-shot download that keeps failing for the whole session.
      RemoteAppConfig.applyCachedStorageBaseUrl();
      RemoteAppConfig.applyCachedRealtime();
      // The icons the panel uploaded: the last map from the device, then every settings answer.
      RemoteIcons.restoreCached();
      RemoteIcons.listen();

      // Notifications setup. onBackgroundMessage is registered inside
      // NotificationService.initialize() — do NOT register it again here.
      // Push isn't needed to render splash/home, so keep FCM init OFF the
      // pre-runApp critical path: fire it unawaited (still capped at 8s so a
      // fresh Firebase project can't hang it). Removes it from time-to-first-frame.
      if (!kIsWeb) {
        unawaited(NotificationService()
            .initialize()
            .timeout(const Duration(seconds: 8), onTimeout: () {}));
      }
    } catch (error, stack) {
      Methods.printLog("❌ Initialization failed: $error");
      Methods.printLog("StackTrace: $stack");
      // Never await Crashlytics here, and never call it when Firebase itself
      // failed to boot: a throw inside this catch would skip
      // FlutterNativeSplash.remove() below and freeze the splash.
      if (crashlyticsReady) {
        unawaited(FirebaseCrashlytics.instance
            .recordError(error, stack, fatal: true)
            .catchError((swallowedError, swallowedStack) { logSwallowed(swallowedError, swallowedStack, 'main.recordFatal'); }));
      }
    }

    if (!kIsWeb) FlutterNativeSplash.remove();

    FlutterError.onError = (FlutterErrorDetails details) {
      if (KnownErrors.isQuietStack(details.stack)) {
        Methods.printLog('⚠️ Snoozing package error: ${details.summary}');
        return; // Skip Crashlytics (plugin reply bounce, e.g. DartMessenger)
      }
      if (details.toString().contains('Invalid state transition')) {
        // Log but don't crash
        Methods.printLog('Suppressed lifecycle error: ${details.summary}');
        return;
      }
      if (!crashlyticsReady) {
        FlutterError.presentError(details);
        return;
      }
      // Errors a module registered as recoverable are recorded non-fatal so they don't show
      // up as an app crash. Everything else is recorded as a real Flutter error.
      if (KnownErrors.isNonFatal(details.toString(), stack: details.stack)) {
        FirebaseCrashlytics.instance.recordFlutterError(details, fatal: false);
        return;
      }
      FirebaseCrashlytics.instance.recordFlutterError(details);
      FlutterError.presentError(details);
    };

    // The app carries no colour and no translation file. A phone that holds both (the last panel answer, restored above, and the
    // texts of its language) goes straight in. The first start, or a damaged colour cache, waits behind one neutral screen (white or
    // black, a loading circle, nothing written) while the panel answers: it asks three times, then the same screen offers a retry
    // button and waits for a tap. A kept answer short of a role the app learnt since is completed from its nearest roles and goes
    // straight in too; the gate asks the panel for the real value in the background. Newer texts arrive with the version
    // /config/settings carries.
    // Native builds retain the strict panel-colour/language gate. Web gets a
    // neutral palette above and must render immediately even when the API is
    // offline; its first network reads are deliberately post-frame.
    final booted = kIsWeb
        ? false
        : await AppBoot.gate(
            show: runApp,
            fetchColors: () => di<ColorsBloc>()
                .fetchAndApplyColors(forceRefresh: true)
                .timeout(const Duration(seconds: 12), onTimeout: () => false),
          );
    // Deferred feature startup is best-effort on web: a plugin or optional
    // feature must never prevent runApp() and leave the browser on a blank page.
    try {
      final deferredStartup = DependencyInjectionService.registerDeferred();
      if (kIsWeb) {
        await deferredStartup.timeout(const Duration(seconds: 4));
      } else {
        await deferredStartup;
      }
    } catch (error, stack) {
      Methods.printLog('Deferred feature registration failed; continuing to render app: $error');
      Methods.printLog('$stack');
    }
    if (!kIsWeb && !booted && !AuthService().isAuthenticated) {
      // /config/settings is closed before sign-in: the language list carries the version.
      unawaited(LanguageCatalog.syncFromList());
    }

    // Run the app safely after initialization
    runApp(
      EasyLocalization(
          path: LocaleKeys.noAssetPath,
          fallbackLocale: const Locale(AppLanguage.fallbackCode),
          // AppLanguage owns the stored preference. Letting easy_localization
          // keep a second copy is what allowed the UI language and the API
          // language to drift apart.
          saveLocale: false,
          ignorePluralRules: AppLanguage.ignorePluralRules,
          assetLoader: const LocaleKeys(),
          startLocale: AppLanguage.locale,
          supportedLocales: AppLanguage.supportedLocales,
          child: Builder(
            builder: (context) {
              return MediaQuery(
                data: MediaQuery.of(context).copyWith(
                  textScaler: MediaQuery.textScalerOf(context).clamp(
                    minScaleFactor: 1.0,
                    maxScaleFactor: 1.0,
                  ),
                ),
                child: AppGoApp(),
              );
            },
          ),
        ),
    );

    // Deferred to after first frame: these are already non-blocking, but keeping
    // them out of the pre-runApp block trims the time-to-first-frame window.
    WidgetsBinding.instance.addPostFrameCallback((_) {
      // Browser startup is UI-first: translations and colours are bounded,
      // best-effort requests. Failure never blocks or removes the first frame.
      if (kIsWeb) {
        unawaited(_webStartupTask(
          'translations',
          () => LanguageCatalog.syncFromList()
              .timeout(const Duration(seconds: 20)),
        ));
        unawaited(_webStartupTask(
          'colors',
          () => di<ColorsBloc>()
              .fetchAndApplyColors(forceRefresh: true)
              .timeout(const Duration(seconds: 12)),
        ));
      }
      // Non-blocking: cache eviction
      unawaited(CacheClearers.evictExpired());
      unawaited(CacheSpace.sweepOrphans());
    });
  }, (error, stack) => UncaughtErrors.zone(error, stack, firebaseReady: crashlyticsReady));
}

/// Runs an optional browser boot request without taking down the visible UI.
Future<void> _webStartupTask(String name, Future<dynamic> Function() task) async {
  void showFailure() {
    final context = navKey.currentContext;
    if (context == null) return;
    final messenger = ScaffoldMessenger.maybeOf(context);
    messenger?.hideCurrentSnackBar();
    messenger?.showSnackBar(
      SnackBar(
        content: Text('تعذر الاتصال بالخادم ($name). الواجهة تعمل، أعد المحاولة لاحقاً.'),
        duration: const Duration(seconds: 6),
      ),
    );
  }

  try {
    final result = await task();
    if (result == false) showFailure();
  } catch (error, stack) {
    Methods.printLog('Web startup $name failed; continuing with cached/default UI: $error');
    Methods.printLog('$stack');
    showFailure();
  }
}

/// Initializes Firebase from the runtime (panel-driven) options when available,
/// otherwise without options so the native config (FCM hybrid) drives it.
///
/// Fallback chain (the fresh -> last-persisted links are resolved inside
/// [FirebaseConfigStore.load]; this is the final neutral link): a non-null
/// [options] is the runtime identity; a null [options] means no runtime config
/// resolved, so we initialize WITHOUT options and let the bundled native
/// google-services.json / GoogleService-Info.plist serve the FCM isolate.
Future<void> _initFirebase(FirebaseOptions? options) async {
  // Browser startup does not require native Firebase/FCM initialization.
  // Web Firebase configuration is optional and must not block the first frame.
  if (kIsWeb) return;
  try {
    if (options != null) {
      await Firebase.initializeApp(options: options);
    } else {
      Methods.printLog(
          "⚠️ No runtime Firebase config — initializing from native config (FCM hybrid)");
      await Firebase.initializeApp();
    }
    firebaseReady = true;
  } catch (e) {
    // Boot with no panel config and no bundled native config:
    // Firebase simply isn't available yet. The app must still reach the home
    // screen (FCM stays off until the panel is filled), so
    // never let this abort initialization — that froze the splash forever.
    Methods.printLog(
        "⚠️ Firebase unavailable (no panel + no native config) — continuing without it: $e");
  }
}

Future<void> _openHiveBoxes() async {
  // The base's own box; every feature opens its boxes by naming them ([HiveBoxOwner]).
  await Future.wait([
    for (final box in {KeysManager.USER_BOX, ...FeatureHooks.hiveBoxes(appModules)}) HiveManager().openBox(box),
  ]);
  Methods.printLog("✅ Hive boxes opened");
}

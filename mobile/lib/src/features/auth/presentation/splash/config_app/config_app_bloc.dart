import 'package:general/src/core/base/app_features.dart';
import 'package:general/src/core/base/payload_keys.dart';
import 'dart:convert';
import 'dart:async';
import 'package:general/src/core/utils/login_video_store.dart';
import 'package:general/src/features/auth/data/model/config_model.dart';
import 'package:general/src/features/auth/domain/use_cases/config_app_uc.dart';
import 'package:general/src/features/auth/presentation/splash/colors_bloc/colors_bloc.dart';
import 'package:general/src/features/auth/presentation/splash/config_app/app_config_dispatch.dart';
import 'package:general/src/core/index.dart';

part 'config_app_event.dart';
part 'config_app_state.dart';

/// Network trouble, a timeout, or a server that is down: the failures a second
/// try can fix.
@visibleForTesting
bool isTransientConfigFailure(NetworkExceptions? failure) =>
    failure is NoInternetConnection ||
    failure is RequestTimeout ||
    failure is SendTimeout ||
    failure is InternalServerError ||
    failure is ServiceUnavailable;

class ConfigAppBloc extends Bloc<BaseConfigAppEvent, ConfigAppState> {
  final GetConfigAppUseCase configAppUseCase;
  final Duration retryDelay;

  /// The whole splash may spend this long on config tries; past it the user
  /// gets the error screen instead of a longer wait.
  final Duration retryBudget;

  /// The splash waits this long for the panel colors; past it the app opens on the colors the phone
  /// already holds (the boot guarantees it holds some) and the fetch finishes in the background.
  final Duration colorsWait;

  /// [retryDelay], [retryBudget] and [colorsWait] are only overridden by tests.
  ConfigAppBloc({
    required this.configAppUseCase,
    this.retryDelay = const Duration(seconds: 2),
    this.retryBudget = const Duration(seconds: 25),
    this.colorsWait = const Duration(seconds: 4),
  }) : super(const ConfigAppState()) {
    on<ConfigAppEvent>(_configApp);
  }

  Future<void> _freshColors() => di<ColorsBloc>()
      .fetchAndApplyColors(forceRefresh: true)
      .timeout(colorsWait, onTimeout: () => false);

  Future<void> _configApp(
    ConfigAppEvent event,
    Emitter<ConfigAppState> emit,
  ) async {
    di<ColorsBloc>().applyCachedColors();
    applyCachedConfig();
    emit(state.copyWith(requestState: RequestState.loading));

    final body = ConfigModelBody(
      appVersion: event.versionApp,
      devicePlatform: event.devicePLATFORM,
    );
    final clock = Stopwatch()..start();
    var result = await configAppUseCase(body);
    // A slow first launch (cold network, emulated CPU) fails once and works on
    // the next try: retry quietly twice before the user ever sees an error.
    // Only a failure that can pass by itself is retried: a refusal (403, an
    // update-required answer, a ban) answers the same every time, and trying
    // again only holds the user on the splash.
    for (var attempt = 0;
        attempt < 2 &&
            isTransientConfigFailure(result.fold((l) => l, (_) => null)) &&
            clock.elapsed + retryDelay < retryBudget;
        attempt++) {
      await Future<void>.delayed(retryDelay);
      result = await configAppUseCase(body);
    }

    await result.fold(
      (failure) {
        emit(state.copyWith(requestState: kIsWeb ? RequestState.empty : RequestState.error));
      },
      (config) async {
        ConstantsManager.appURL = config.appURL ?? "";
        // Cache config values
        cacheConfigValues(config);

        // Login background video: NOT awaited -- a 10 MB download must
        // never hold the splash; the login screen picks the file up when it lands.
        unawaited(LoginVideoStore.sync(
          config.loginBackgroundVideo,
          config.loginBackgroundVideoVersion,
        ));

        final hasToken = Methods.getUserToken().isNotEmpty;

        if (hasToken) {
          // A phone that holds no colours (a build that kept no palette, a damaged cache) never gets here: AppBoot asks the
          // panel for them before the first screen, so only the panel's own "updated" asks again.
          final isUpdated = config.isColorUpdated ?? false;

          // Colors changed in the panel: fetch + APPLY the new colors into
          // ColorManager BEFORE emitting `loaded` (which drives the splash to
          // navigate). The post-splash tree then builds against the fresh
          // colors on this very launch. Awaiting here is the fix for the bug
          // where colors only appeared after several enter/exit cycles —
          // previously this was fire-and-forget and the tree built against the
          // old cached colors, picking up the new ones only on a later launch.
          // No change → keep cache-first (already applied at the top of this
          // handler) so the perf path is untouched.
          if (isUpdated) {
            Methods.printLog(
              "Colors updated, fetching colors ${config.isColorUpdated}",
            );
            // Panel colors changed → bypass the dio HTTP cache so the GET hits
            // the server and overwrites the stale 1-hour cached entry. The
            // unchanged path never reaches here and keeps serving the cache.
            await _freshColors();
          }

          emit(
            state.copyWith(
              requestState: RequestState.loaded,
              config: config,
            ),
          );

          // The panel marked these caches stale. The base names no feature:
          // each module that owns one reads its own name from the snapshot, and
          // stamps its client time after a SUCCESSFUL fetch so the signal turns
          // itself off on the next app-check.
          await dispatchAppConfig(config);

          if (config.isBackgroundUpdated == true) {
            // The background payload rides colors/v2; force-refresh it unless
            // the colors flow above already did (isUpdated ⇒ same fetch ran).
            if (!isUpdated) {
              await _freshColors();
            }
          }

          // Data a feature needs is not fetched on cold start: the feature
          // fetches it lazily where it uses it.
        } else {
          di<ColorsBloc>().add(const FetchColorsEvent());
          emit(
            state.copyWith(
              requestState: RequestState.empty,
              config: config,
            ),
          );
        }
      },
    );
  }
}

// Apply cached config values
void applyCachedConfig() {
  ConstantsManager.appURL = HiveManager()
          .getData<String>(KeysManager.USER_BOX, KeysManager.APP_URL_KEY) ??
      "";
  ConstantsManager.loadingAnimationUrl = HiveManager().getData<String>(
          KeysManager.USER_BOX, KeysManager.LOADING_ANIMATION_URL_KEY) ??
      '';
  // The cache of a key no code reads any more is cleared once.
  for (final key in KeysManager.RETIRED_CONFIG_KEYS) {
    if (HiveManager().getData<Object>(KeysManager.USER_BOX, key) != null) {
      unawaited(HiveManager().deleteData(KeysManager.USER_BOX, key));
    }
  }
  // Whatever a feature keeps from the last answer is put back by its owner.
  PayloadKeys.replayKept();
  // The last features table the server sent: restored before it answers
  // again, so installed tabs (voice rooms) never vanish while it wakes.
  final keptFeatures = HiveManager()
      .getData<String>(KeysManager.USER_BOX, KeysManager.FEATURES_TABLE_KEY);
  if (keptFeatures != null && keptFeatures.isNotEmpty) {
    try {
      AppFeatures.applyFromJson(jsonDecode(keptFeatures));
    } catch (_) {
      // A damaged cache reopens everything, exactly as no table does.
    }
  }
}

// Cache config values
void cacheConfigValues(ConfigModel config) {
  HiveManager().saveData(
      KeysManager.USER_BOX, KeysManager.APP_URL_KEY, config.appURL ?? "");
  ConstantsManager.loadingAnimationUrl = config.loadingAnimationUrl;
  HiveManager().saveData(KeysManager.USER_BOX,
      KeysManager.LOADING_ANIMATION_URL_KEY, config.loadingAnimationUrl);
  HiveManager().saveData(KeysManager.USER_BOX,
      KeysManager.IS_DARK_MODE_ENABLED_KEY, config.isDarkModeEnabled ?? false);
  HiveManager().saveData(KeysManager.USER_BOX,
      KeysManager.IS_BODY_THEME_ENABLED_KEY, config.isBodyThemeEnabled ?? false);
  HiveManager().saveData(KeysManager.USER_BOX, KeysManager.BODY_THEME_TYPE_KEY,
      config.backgroundBodyTheme?.type ?? '');
  HiveManager().saveData(
      KeysManager.USER_BOX,
      KeysManager.BODY_THEME_GRADIENT_ONE_KEY,
      config.backgroundBodyTheme?.gradientOne ?? '');
  HiveManager().saveData(
      KeysManager.USER_BOX,
      KeysManager.BODY_THEME_GRADIENT_TWO_KEY,
      config.backgroundBodyTheme?.gradientTwo ?? '');
  HiveManager().saveData(
      KeysManager.USER_BOX,
      KeysManager.BODY_THEME_GRADIENT_THREE_KEY,
      config.backgroundBodyTheme?.gradientThree ?? '');
  HiveManager().saveData(KeysManager.USER_BOX, KeysManager.BODY_THEME_IMAGE_KEY,
      config.backgroundBodyTheme?.image ?? '');

  ConstantsManager.bodyThemeNotifier.value++;
}

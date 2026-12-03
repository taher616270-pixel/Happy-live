import 'package:flutter/foundation.dart';
import 'package:flutter/widgets.dart';
import 'package:flutter/material.dart' show MaterialPageRoute;
import 'package:general/src/features/animated_media/animated_media_routes.dart';
import 'package:general/src/features/animated_media/dev/animated_media_dev_page.dart';
import 'package:general/src/features/animated_media/animated_kind.dart';
import 'package:general/src/features/animated_media/cache/alpha_cache_manager.dart';
import 'package:general/src/features/animated_media/cache/svga_cache_manager.dart';
import 'package:general/src/features/animated_media/cache/svga_movie_cache.dart';
import 'package:general/src/features/animated_media/cache/vap_cache_manager.dart';
import 'package:general/src/features/animated_media/cache/video_cache_manager.dart';
import 'package:general/src/features/animated_media/widgets/cache_alpha_widget.dart';
import 'package:general/src/features/animated_media/widgets/cache_pag_widget.dart';
import 'package:general/src/features/animated_media/widgets/cache_svga_widget.dart';
import 'package:general/src/features/animated_media/widgets/cache_vap_widget.dart';
import 'package:general/src/features/animated_media/widgets/cache_video_widget.dart';
import 'package:general/src/features/animated_media/widgets/lottie_widget.dart';
import 'package:general/src/features/animated_media/asset_kind.dart';
import 'package:general/src/features/animated_media/widgets/show_svga.dart';
import 'package:general/src/core/base/animated_asset_renderers.dart';
import 'package:general/src/core/base/cache_clearers.dart';
import 'package:general/src/core/base/feature_module.dart';
import 'package:general/src/core/base/known_errors.dart';
import 'package:get_it/get_it.dart';

/// Plugs the animation player into the base: the renderers every screen asks
/// for through [AnimatedAsset] and the caches the app's cleanup reaches through
/// [CacheClearers]. Without this module (the component absent) animated assets
/// draw an empty box and there are no caches to clear.
class AnimationPlayerModule implements FeatureModule {
  @override
  void registerDependencies(GetIt di) {
    // A plugin reply bounce (flutter_vap2 NativeVapView) is not an app crash: swallowed, and recorded non-fatal
    // when it reaches the zone. Device-level video/codec playback errors are non-fatal too.
    KnownErrors.registerQuiet(stack: const ['package:flutter_vap2/', 'Reply already submitted', 'DartMessenger']);
    KnownErrors.registerNonFatal(const [
      'Reply already submitted',
      'DartMessenger',
      'VideoError',
      'ExoPlaybackException',
      'MediaCodecVideoRenderer',
    ]);
    animatedAssetRenderers
      ..register(AnimatedAssetRenderer(
        id: 'animation_player.svga',
        matches: (r) => assetKindOfRequest(r) == AssetKind.svga && !r.isLocal,
        kind: AnimatedKind.svga,
        extensions: const {'svga'},
        build: (context, r) => CacheSvgaWidget(
          url: r.url ?? '',
          width: r.width,
          height: r.height,
          boxFit: r.fit,
          radius: r.radius,
          shape: r.shape,
          detectError: r.detectError,
          playOnce: r.playOnce,
          onPlaybackCompleted: r.onFinished,
          muted: r.muted,
          soundOnce: r.soundOnce,
          pauseWhenHidden: r.pauseWhenHidden,
          hideStates: r.hideStates,
          hideLoadingAndError: r.hideLoadingAndError,
        ),
      ))
      ..register(AnimatedAssetRenderer(
        id: 'animation_player.svga_player',
        matches: (r) => assetKindOfRequest(r) == AssetKind.svga && r.isLocal,
        kind: AnimatedKind.svgaPlayer,
        build: (context, r) => ShowSVGA(
          width: r.width,
          height: r.height,
          url: r.url,
          svgaAssetPath: r.assetPath,
          fileCacheSvga: r.file,
          fit: r.fit,
          isNeedToRepeat: r.loop,
          pngImg: r.pngImg,
          isPlaying: r.isPlaying,
          isPhoto: r.isPhoto,
          pauseWhenHidden: r.pauseWhenHidden,
          muted: r.muted,
          soundOnce: r.soundOnce,
        ),
      ))
      ..register(AnimatedAssetRenderer(
        id: 'animation_player.pag',
        matches: (r) => assetKindOfRequest(r) == AssetKind.pag,
        kind: AnimatedKind.pag,
        extensions: const {'pag'},
        build: (context, r) => CachePagWidget(
          url: r.url ?? '',
          width: r.width,
          height: r.height,
          loop: r.loop,
        ),
      ))
      ..register(AnimatedAssetRenderer(
        id: 'animation_player.alpha',
        matches: (r) => assetKindOfRequest(r) == AssetKind.alphaMp4,
        kind: AnimatedKind.alpha,
        build: (context, r) => CacheAlphaWidget(
          url: r.url ?? '',
          width: r.width,
          height: r.height,
          isLoop: r.loop,
          pauseWhenHidden: r.pauseWhenHidden,
          detectError: r.detectError,
          onPlaybackCompleted: r.onFinished,
          muted: r.muted,
          soundOnce: r.soundOnce,
        ),
      ))
      ..register(AnimatedAssetRenderer(
        id: 'animation_player.vap',
        matches: (r) => assetKindOfRequest(r) == AssetKind.vap,
        kind: AnimatedKind.vap,
        build: (context, r) => CachedVapWidget(
          url: r.url ?? '',
          width: r.width,
          height: r.height,
          isLoop: r.loop,
          pauseWhenHidden: r.pauseWhenHidden,
          detectError: r.detectError,
          onPlaybackCompleted: r.onFinished,
          muted: r.muted,
          soundOnce: r.soundOnce,
        ),
      ))
      ..register(AnimatedAssetRenderer(
        id: 'animation_player.mp4',
        matches: (r) => assetKindOfRequest(r) == AssetKind.mp4,
        kind: AnimatedKind.mp4,
        extensions: const {'mp4'},
        build: (context, r) => CacheVideoWidget(
          videoUrl: r.url ?? '',
          width: r.width,
          height: r.height,
          playOnce: r.playOnce,
          loop: r.loop,
          muted: r.muted,
          soundOnce: r.soundOnce,
          detectError: r.detectError,
          onPlaybackCompleted: r.onFinished,
        ),
      ))
      ..register(AnimatedAssetRenderer(
        id: 'animation_player.lottie',
        kind: AnimatedKind.lottie,
        extensions: const {'json'},
        matches: (r) => assetKindOfRequest(r) == AssetKind.lottie,
        build: (context, r) => CacheLottieWidget(
          url: r.assetPath == null ? (r.url ?? '') : null,
          assetPath: r.assetPath,
          pauseInBackground: r.pauseWhenHidden,
          width: r.width,
          height: r.height,
          fit: r.fit,
          loop: r.loop,
          detectError: r.detectError,
        ),
      ));
    cacheClearers
      ..register(CacheClearer(
        id: 'animation_player.svga',
        evictExpired: () => SVGAAssetCacheManager().evictExpiredCache(),
        clearAll: () => SVGAAssetCacheManager().clearAllCache(),
        clearLegacy: () => SVGAAssetCacheManager().clearLegacyLayout(),
        sizeBytes: () => SVGAAssetCacheManager().getCacheSize(),
        trimMemory: SvgaMovieCache.instance.clear,
      ))
      ..register(CacheClearer(
        id: 'animation_player.video',
        evictExpired: () => VideoAssetCacheManager().evictExpiredCache(),
        clearAll: () => VideoAssetCacheManager().clearAllCache(),
        clearLegacy: () => VideoAssetCacheManager().clearLegacyLayout(),
        sizeBytes: () => VideoAssetCacheManager().getCacheSize(),
      ))
      ..register(CacheClearer(
        id: 'animation_player.vap',
        evictExpired: () => VapAssetCacheManager().evictExpiredCache(),
        clearAll: () => VapAssetCacheManager().clearAllCache(),
        clearLegacy: () => VapAssetCacheManager().clearLegacyLayout(),
        sizeBytes: () => VapAssetCacheManager().getCacheSize(),
      ))
      ..register(CacheClearer(
        id: 'animation_player.alpha',
        evictExpired: () => AlphaAssetCacheManager().evictExpiredCache(),
        clearAll: () => AlphaAssetCacheManager().clearAllCache(),
        clearLegacy: () => AlphaAssetCacheManager().clearLegacyLayout(),
        sizeBytes: () => AlphaAssetCacheManager().getCacheSize(),
      ));
  }

  @override
  Route<dynamic>? generateRoute(RouteSettings settings) {
    if (kDebugMode && settings.name == AnimatedMediaRoutes.dev) {
      return MaterialPageRoute(settings: settings, builder: (_) => const AnimatedMediaDevPage());
    }
    return null;
  }
}

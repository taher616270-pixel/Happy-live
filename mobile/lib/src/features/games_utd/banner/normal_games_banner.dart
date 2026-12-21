import 'package:general/src/core/base/places.dart';
import 'package:general/src/features/games_utd/games_utd_assets.dart';
import 'dart:io';
import 'dart:ui' as ui;
import 'package:general/src/core/cache/image_cache_manager.dart';
import 'package:general/src/features/animated_media/cache/svga_movie_cache.dart';
import 'package:general/src/core/index.dart';
import 'package:flutter_svga/flutter_svga.dart';

class NormalGamesBanner extends StatefulWidget {
  const NormalGamesBanner({
    super.key,
    required this.userImage,
    required this.username,
    required this.coins,
    required this.gameImage,
    required this.speed,
  });
  final String userImage, username, coins, gameImage, speed;

  /// For tests: how the animation and the two pictures (a local path, or '' when none) are loaded.
  @visibleForTesting
  static Future<MovieEntity?> Function(String asset)? animationLoader;
  @visibleForTesting
  static Future<String> Function(String path)? pictureLoader;

  @override
  State<NormalGamesBanner> createState() => _NormalGamesBannerState();
}

class _NormalGamesBannerState extends State<NormalGamesBanner>
    with SingleTickerProviderStateMixin {
  late SVGAAnimationController animationController;
  final AssetCacheManager _assetCacheManager = AssetCacheManager();

  @override
  void initState() {
    super.initState();
    animationController = SVGAAnimationController(vsync: this);
    loadAnimation();
  }

  Future<String> _loadCachedOrRemoteAsset(String path) async {
    final loader = NormalGamesBanner.pictureLoader;
    if (loader != null) return loader(path);
    File? assetFile;
    try {
      assetFile = await _assetCacheManager.getCachedAsset(path);
      if (assetFile != null) {
        path = assetFile.path;
      }
    } catch (error) {
      Methods.printLog("failed_to_load_asset");
    }
    return assetFile?.path ?? "";
  }

  // After every wait the banner may be gone and its controller disposed, and the head of the queue is then another
  // banner, so a gone banner touches neither.
  void loadAnimation() async {
    final videoItem = await (NormalGamesBanner.animationLoader ??
        SvgaMovieCache.instance.loadFromAsset)(GamesUtdAssets.bannerGameWinSVGA);
    if (!mounted) return;
    if (videoItem == null) {
      // A banner that cannot load must leave the head of the queue, or the whole queue freezes.
      _skipAndAdvanceQueue();
      return;
    }

    animationController.videoItem = videoItem;

    if (widget.speed == "fast") {
      animationController.duration = const Duration(seconds: 2);
    }

    String gameImage = widget.gameImage.isNotEmpty
        ? await _loadCachedOrRemoteAsset(widget.gameImage)
        : "";
    if (!mounted) return;
    String userImage = widget.userImage.isNotEmpty
        ? await _loadCachedOrRemoteAsset(widget.userImage)
        : "";
    if (!mounted) return;

    if (gameImage.isNotEmpty) {
      try {
        final Uint8List imageBytes = await File(gameImage).readAsBytes();
        final ui.Image image =
            await decodeImageFromList(imageBytes.buffer.asUint8List());
        animationController.videoItem?.dynamicItem.setImage(image, "game");
      } catch (e) {
        debugPrint('Error loading cached game image: $e');
      }
    } else if (widget.gameImage.isNotEmpty) {
      try {
        await animationController.videoItem?.dynamicItem
            .setImageWithUrl(EndPoints.getImage(widget.gameImage), "game");
      } catch (e) {
        debugPrint('Error loading remote game image: $e');
      }
    }
    if (!mounted) return;

    if (userImage.isNotEmpty) {
      try {
        final Uint8List imageBytes = await File(userImage).readAsBytes();
        final ui.Image image =
            await decodeImageFromList(imageBytes.buffer.asUint8List());
        animationController.videoItem?.dynamicItem
            .setImage(image, "sendheadimg");
      } catch (e) {
        debugPrint('Error loading cached user image: $e');
      }
    } else if (widget.userImage.isNotEmpty) {
      try {
        await animationController.videoItem?.dynamicItem.setImageWithUrl(
            EndPoints.getImage(widget.userImage), "sendheadimg");
      } catch (e) {
        debugPrint('Error loading remote user image: $e');
      }
    }
    if (!mounted) return;

    animationController.videoItem?.dynamicItem.setText(
      TextPainter(
        text: TextSpan(
          children: [
            TextSpan(
              text: widget.coins,
              style: context.bodyMedium.size(20).bold.colorExt(
                    AppRole.onDark,
                  ),
            ),
          ],
        ),
      ),
      'font_ffffff_108_28_26',
    );

    animationController.videoItem?.dynamicItem.setText(
      TextPainter(
        text: TextSpan(
          children: [
            TextSpan(
              text: widget.username,
              style: context.bodyMedium.size(18).bold.colorExt(
                    AppRole.onDark,
                  ),
            ),
          ],
        ),
      ),
      'sendfont_ffffff_330_30_24',
    );

    try {
      animationController.forward().whenComplete(
        () {
          animationController.clear();
          Places.read<void Function()>('strip.queue', 'dismiss')?.call();
        },
      );
    } catch (_) {
      _skipAndAdvanceQueue();
    }
  }

  /// Drops the head and moves on when this banner cannot animate, so it never freezes the shared queue.
  void _skipAndAdvanceQueue() {
    Places.read<void Function()>('strip.queue', 'dismiss')?.call();
  }

  @override
  void dispose() {
    animationController.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return SVGAImage(animationController);
  }
}

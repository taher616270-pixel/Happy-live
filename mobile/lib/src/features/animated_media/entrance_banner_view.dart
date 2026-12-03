import 'package:general/src/core/utils/url_extension.dart';
import 'package:general/src/features/animated_media/animated_media_strings.dart';
import 'package:general/src/features/animated_media/asset_kind.dart';
import 'dart:io';
import 'dart:ui' as ui;
import 'package:general/src/core/cache/image_cache_manager.dart';
import 'package:general/src/features/animated_media/cache/svga_movie_cache.dart';
import 'package:general/src/core/index.dart';
import 'package:flutter_svga/flutter_svga.dart';
import 'package:general/src/features/animated_media/widgets/cache_video_widget.dart';
import 'package:general/src/features/animated_media/pag/pag_feature.dart';
import 'package:general/src/features/animated_media/pag/pag_source.dart';
import 'package:general/src/features/animated_media/pag/pag_view.dart';
import 'package:general/src/core/utils/asset_origin.dart';

/// The size of the name drawn into an asset's own text slot: the slot is authored for it, so it is not a screen text size.
const double _entranceSlotTextSize = 25;

/// The name printed on an entrance effect: the whole name up to 16 letters,
/// otherwise the first word cut at 16 with an ellipsis.
String entranceDisplayName(Object? raw) {
  if (raw == null) return '';
  final name = raw.toString();
  final first = name.split(' ').first.characters;
  // 16 letters as the user sees them: a cut by UTF-16 units would split an emoji or a styled letter in two halves and the text engine throws.
  if (first.length > 16) return '${first.take(16)}...';
  return name;
}

/// The name as the `{name}` argument of an entrance line: wrapped in a Unicode
/// first-strong isolate (U+2068 .. U+2069) so a Latin name inside an Arabic or
/// Urdu sentence (or an Arabic name inside an English one) keeps its own
/// direction and does not reorder the words around it (app#170).
String entranceIsolatedName(String name) => '\u2068$name\u2069';

/// The direction the entrance line is laid out in: the app language's. A line
/// painted as LTR in Arabic printed "الغرفة Utd Steam دخل" (app#170).
ui.TextDirection entranceTextDirection() =>
    AppLanguage.isRtl ? ui.TextDirection.rtl : ui.TextDirection.ltr;

/// «{name} Entered the room» in the app language, from the translation
/// template, with the name isolated.
String entranceEnteredLine(String name) => AnimatedMediaStrings.userEnteredRoom
    .tr(namedArgs: {'name': entranceIsolatedName(name)});

/// The lower-cased extension of the URL's path: a query string or fragment
/// (`.../w.webp?v=3`, signed links) never hides it (app#173).
String entranceExtension(String? url) => assetUrlExtension(url);

/// Picks the player from the PATH of the URL, with the base's [AssetKind]:
/// PNG/JPG/WebP/GIF are all drawn as an image (Flutter's image codec animates
/// WebP and GIF itself); `.pag` only while `features.pag` is on, otherwise it
/// is [AssetKind.unknown].
AssetKind entranceAssetKind(String? url, {required bool pagEnabled}) {
  final kind = assetKindOf(null, url: url);
  switch (kind) {
    case AssetKind.svga:
    case AssetKind.image:
    case AssetKind.mp4:
      return kind;
    case AssetKind.pag:
      return pagEnabled ? kind : AssetKind.unknown;
    case AssetKind.vap:
    case AssetKind.alphaMp4:
    case AssetKind.lottie:
    case AssetKind.unknown:
      return AssetKind.unknown;
  }
}

/// The `wappelType` the widget keys its player on.
String? entranceTypeName(AssetKind kind) => switch (kind) {
      AssetKind.svga => 'svga',
      AssetKind.image => 'png',
      AssetKind.mp4 => 'mp4',
      AssetKind.pag => 'pag',
      _ => null,
    };

/// The log line written when an entrance asset has no player and the default
/// wabble is shown instead.
String entranceUnsupportedMessage(String? url, {required bool pagEnabled}) {
  final ext = entranceExtension(url);
  final why = ext == 'pag' && !pagEnabled
      ? 'features.pag is off'
      : (ext.isEmpty ? 'no file extension' : 'format ".$ext" is not supported');
  return 'Entrance banner: $why ($url); showing the default wabble';
}

/// True when the SVGA asset reserves a text slot for the name. Wabbles
/// uploaded without a key map have none, so the name is drawn into the
/// animation itself (see [entranceNameHostKey]) instead (app#161).
bool entranceHasTextSlot(Map<String, dynamic>? keyMap) =>
    keyMap != null && keyMap.values.any((v) => v == 'text');

/// The sprite that carries the name for an asset without a text slot: the
/// widest one over the whole timeline, i.e. the banner body. Drawing into it
/// makes the name follow the asset's own right-to-left motion frame by frame.
String? entranceNameHostKey(MovieEntity movie) {
  String? key;
  double widest = 0;
  for (final sprite in movie.sprites) {
    if (sprite.imageKey.isEmpty) continue;
    for (final frame in sprite.frames) {
      if (frame.hasLayout() && frame.layout.width > widest) {
        widest = frame.layout.width;
        key = sprite.imageKey;
      }
    }
  }
  return key;
}

/// Draws [text] centred in the host sprite, shrunk to fit 60% of its width.
void entranceAttachNameDrawer(
  MovieEntity movie,
  SVGADynamicEntity dynamicItem,
  String hostKey,
  String text, {
  ui.TextDirection? textDirection,
}) {
  final host = movie.sprites.firstWhere((s) => s.imageKey == hostKey);
  double tallest = 0;
  for (final f in host.frames) {
    if (f.hasLayout() && f.layout.height > tallest) tallest = f.layout.height;
  }
  if (tallest <= 0) return;
  final painter = TextPainter(
    text: TextSpan(
      text: text,
      style: TextStyle(
        fontSize: tallest * 0.3,
        fontWeight: FontWeight.bold,
        color: AppRole.onDark,
      ),
    ),
    maxLines: 1,
    textAlign: TextAlign.center,
    textDirection: textDirection ?? entranceTextDirection(),
  )..layout();
  dynamicItem.setDynamicDrawer((Canvas canvas, int frameIndex) {
    if (frameIndex < 0 || frameIndex >= host.frames.length) return;
    final frame = host.frames[frameIndex];
    if (!frame.hasLayout() || frame.layout.width <= 0) return;
    if (frame.hasAlpha() && frame.alpha <= 0) return;
    final w = frame.layout.width;
    final h = frame.layout.height;
    final scale = painter.width > w * 0.6 ? (w * 0.6) / painter.width : 1.0;
    canvas.save();
    canvas.translate(w / 2, h / 2);
    canvas.scale(scale);
    painter.paint(canvas, Offset(-painter.width / 2, -painter.height / 2));
    canvas.restore();
  }, hostKey);
}

/// The sprite key that holds the baked "load failed" avatar placeholder, or
/// null when the asset has none. Wabbles are authored with a sprite named
/// `Avatar` (any case); a key map that already maps an `avatar` slot is
/// handled by the key-map loop, so it is skipped here (app#177).
String? entranceAvatarKey(MovieEntity movie, Map<String, dynamic>? keyMap) {
  if (keyMap != null && keyMap.values.any((v) => v == 'avatar')) return null;
  for (final sprite in movie.sprites) {
    if (sprite.imageKey.toLowerCase() == 'avatar') return sprite.imageKey;
  }
  return null;
}

/// [src] centre-cropped to a square and clipped to a circle, [size] px wide.
Future<ui.Image> entranceCircleImage(ui.Image src, {int size = 128}) {
  final recorder = ui.PictureRecorder();
  final canvas = Canvas(recorder);
  final side = src.width < src.height ? src.width : src.height;
  final from = Rect.fromLTWH(
    (src.width - side) / 2,
    (src.height - side) / 2,
    side.toDouble(),
    side.toDouble(),
  );
  final to = Rect.fromLTWH(0, 0, size.toDouble(), size.toDouble());
  canvas.clipPath(Path()..addOval(to));
  canvas.drawImageRect(src, from, to, Paint()..filterQuality = FilterQuality.medium);
  return recorder.endRecording().toImage(size, size);
}

/// Puts the entering user's avatar, as a circle, into the [key] sprite.
Future<void> entranceApplyAvatar(
  SVGADynamicEntity dynamicItem,
  String key,
  ui.Image avatar,
) async {
  dynamicItem.setImage(await entranceCircleImage(avatar), key);
}

/// The ONE widget that draws an entrance (wabble) banner: in the room when
/// someone enters, and in the store / bag preview. It owns every per-kind
/// player and, for an SVGA, the user's name (#161/#170) and avatar (#177), so
/// a preview can never differ from what the room shows (app#183).
class EntranceBannerView extends StatefulWidget {
  /// The asset to play (svga / image / mp4 / pag); its extension picks the player.
  final String url;

  /// Shown when [url] has no player here (an unsupported format, or `.pag`
  /// while `features.pag` is off).
  final String? stillImage;
  final String name;
  final String? avatarUrl;
  final Map<String, dynamic>? keyMap;

  /// Null in the room (the banner fills its slot there); the preview sets both.
  final double? width;
  final double? height;

  /// Loop the SVGA instead of playing it once (the preview).
  final bool loop;

  /// The SVGA played to its end, failed to load, or errored: the host clears
  /// whatever it put on screen.
  final VoidCallback? onFinished;

  const EntranceBannerView({
    super.key,
    required this.url,
    required this.name,
    this.stillImage,
    this.avatarUrl,
    this.keyMap,
    this.width,
    this.height,
    this.loop = false,
    this.onFinished,
  });

  @override
  State<EntranceBannerView> createState() => _EntranceBannerViewState();
}

class _EntranceBannerViewState extends State<EntranceBannerView>
    with SingleTickerProviderStateMixin {
  late final SVGAAnimationController _controller;
  final AssetCacheManager _assetCacheManager = AssetCacheManager();
  late final bool _isAR;
  late final AssetKind _kind;

  @override
  void initState() {
    super.initState();
    _isAR = AppLanguage.isRtl;
    _controller = SVGAAnimationController(vsync: this);
    _kind = entranceAssetKind(widget.url, pagEnabled: PagFeature.enabled);
    if (_kind == AssetKind.svga) _loadAnimation();
  }

  Future<String> _loadCachedOrRemoteAsset(String path) async {
    File? assetFile;
    try {
      assetFile = await _assetCacheManager.getCachedAsset(path);
    } catch (error) {
      Methods.printLog("Failed to load asset");
    }
    return assetFile?.path ?? "";
  }

  /// The entering user's avatar, or the app logo when it is missing or
  /// cannot be loaded; null only if even the logo cannot be decoded, in which
  /// case the banner keeps the asset's own placeholder instead of failing.
  Future<ui.Image?> _loadEntranceAvatar(String? userImage) async {
    Future<ui.Image> decode(Uint8List bytes) async {
      final codec = await ui.instantiateImageCodec(bytes);
      final frame = await codec.getNextFrame();
      codec.dispose();
      return frame.image;
    }

    if ((userImage ?? '').isNotEmpty) {
      try {
        final cachedPath = await _loadCachedOrRemoteAsset(userImage!);
        if (cachedPath.isNotEmpty) {
          return await decode(await File(cachedPath).readAsBytes());
        }
      } catch (e) {
        Methods.printLog('Entrance avatar failed, using logo: $e');
      }
    }
    try {
      final data = await rootBundle.load(AssetsManager.logo);
      return await decode(data.buffer.asUint8List());
    } catch (e) {
      return null;
    }
  }

  void _loadAnimation() async {
    try {
      final videoItem = await SvgaMovieCache.instance.loadFromUrl(widget.url);
      if (!mounted) return;
      if (videoItem == null) {
        widget.onFinished?.call();
        return;
      }
      _controller.videoItem = videoItem;

      final String? userImage = widget.avatarUrl;
      final Map<String, dynamic>? keyMap = widget.keyMap;

      if (!entranceHasTextSlot(keyMap)) {
        final hostKey = entranceNameHostKey(videoItem);
        final name = entranceDisplayName(widget.name);
        if (hostKey != null && name.isNotEmpty) {
          entranceAttachNameDrawer(
            videoItem,
            videoItem.dynamicItem,
            hostKey,
            entranceEnteredLine(name),
          );
        }
      }

      final avatarKey = entranceAvatarKey(videoItem, keyMap);
      if (avatarKey != null) {
        final avatar = await _loadEntranceAvatar(userImage);
        if (!mounted) return;
        if (avatar != null) {
          try {
            await entranceApplyAvatar(videoItem.dynamicItem, avatarKey, avatar);
          } catch (e) {
            Methods.printLog('Entrance avatar skipped: $e');
          }
        }
      }

      // An entrance without a key map (no avatar/text slots) is still a valid
      // animation: it must play and clear itself, not freeze on frame 0 with
      // the signal never reset (app#145).
      for (final entry in (keyMap ?? const <String, dynamic>{}).entries) {
        final String key = entry.key;
        final String type = entry.value;

        if (type == 'avatar') {
          final avatar = await _loadEntranceAvatar(userImage);
          if (avatar != null) {
            _controller.videoItem?.dynamicItem.setImage(avatar, key);
          }
        } else if (type == 'text') {
          final String firstName = widget.name.split(' ').first;

          final textPainter = TextPainter(
            text: TextSpan(
              text: entranceEnteredLine(firstName),
              style: TextStyle(
                fontSize: _entranceSlotTextSize.sp,
                fontWeight: FontWeight.bold,
                color: AppRole.onDark,
              ),
            ),
            textAlign: TextAlign.center,
            textDirection: entranceTextDirection(),
          )..layout();

          _controller.videoItem?.dynamicItem.setText(textPainter, key);
        } else {
          Methods.printLog("⚠️ Unknown type '$type' for key '$key'");
        }
      }

      if (!mounted) return;
      if (widget.loop) {
        _controller.repeat();
        return;
      }
      _controller.forward().whenComplete(() {
        _controller.reverse();
        widget.onFinished?.call();
      });
    } catch (e, stack) {
      widget.onFinished?.call();
      Methods.printLog('❌ Error in entrance banner: $e\n$stack');
    }
  }

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  /// The slid banner behind the name: a video or a PAG file for those kinds,
  /// an image (PNG/JPG/WebP/GIF) for everything else.
  Widget _banner(double width, double height) {
    final image = _kind == AssetKind.image
        ? widget.url
        : (widget.stillImage ?? '');
    if (_kind == AssetKind.mp4) {
      if (!AssetOrigin.isTrusted(EndPoints.getImage(widget.url))) {
        Methods.printLog('Entrance banner: video from a foreign host refused (${widget.url})');
        return const SizedBox.shrink();
      }
      return CacheVideoWidget(
        videoUrl: EndPoints.getImage(widget.url),
        height: height,
        width: width,
        playOnce: true,
        muted: true,
      );
    }
    if (_kind == AssetKind.pag) {
      return PagView(
        source: PagSource.resolve(url: EndPoints.getImage(widget.url)),
        width: width,
        height: height,
        loop: false,
        // A file the player cannot play shows nothing (logged), not a stand-in.
      );
    }
    return ImageViewWidget(
      url: image,
      height: height,
      width: width,
      boxFit: BoxFit.contain,
    );
  }

  @override
  Widget build(BuildContext context) {
    if (_kind == AssetKind.svga) {
      return SVGAImage(
        _controller,
        preferredSize: Size(widget.width ?? 300, widget.height ?? 300),
      );
    }
    final width = widget.width ?? ScreenUtil().screenWidth;
    final height = widget.height ?? 40.h;
    return Container(
      height: height,
      width: width,
      padding: context.paddingOnly(
        start: _isAR ? AppSpace.section : AppSpace.lg,
        end: _isAR ? AppSpace.lg : AppSpace.section,
        top: AppSpace.xs,
        bottom: AppSpace.xs,
      ),
      child: Stack(
        alignment: AlignmentDirectional.center,
        children: [
          _banner(width, height),
          ConstrainedBox(
            constraints: BoxConstraints(
              maxWidth: width * 0.5,
              minWidth: 1.w,
            ),
            child: Text(
              entranceEnteredLine(entranceDisplayName(widget.name)),
              maxLines: 1,
              textAlign: TextAlign.center,
              overflow: TextOverflow.ellipsis,
              style: AppText.micro(context, color: AppRole.onDark),
            ),
          ),
        ],
      ),
    );
  }
}

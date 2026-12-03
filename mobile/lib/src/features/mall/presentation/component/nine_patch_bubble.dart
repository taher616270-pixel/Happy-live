import 'dart:async';
import 'dart:collection';
import 'dart:io';
import 'dart:math' as math;
import 'dart:ui' as ui;

import 'package:flutter/widgets.dart';

/// A chat-bubble picture ready to be drawn as a frame: the decoded image and
/// the rectangle of it that is actually painted (everything outside is
/// transparent margin).
class BubbleArt {
  const BubbleArt(this.image, this.painted,
      {this.bodyInsetTop = 0,
      this.bodyInsetBottom = 0,
      this.bodyInsetLeft = 0,
      this.bodyInsetRight = 0,
      this.frameCount = 1,
      this.path});

  final ui.Image image;

  /// How far the solid body of the frame sits inside [painted] at the top and
  /// bottom, in image pixels. Ornaments (crowns, wings, glow, sparkles) stick
  /// out of the body into this band; text placed there lands on them instead
  /// of inside the frame (app#144, 98-character message).
  final double bodyInsetTop;
  final double bodyInsetBottom;

  /// The same, on the left and right (physical sides: the art is not mirrored
  /// for RTL). Wings and bolts that stick out sideways sit in this band.
  final double bodyInsetLeft;
  final double bodyInsetRight;

  /// Bounding box of the non-transparent pixels, in image pixels.
  final Rect painted;

  /// More than 1 for animated art (GIF, animated WebP). [image], [painted] and
  /// the insets are then measured on the first frame, and [path] is what the
  /// frame widget re-opens to play the rest.
  final int frameCount;
  final String? path;

  bool get isAnimated => frameCount > 1;

  /// The same measurements over another frame of the same art.
  BubbleArt withImage(ui.Image frame) => BubbleArt(frame, painted,
      bodyInsetTop: bodyInsetTop,
      bodyInsetBottom: bodyInsetBottom,
      bodyInsetLeft: bodyInsetLeft,
      bodyInsetRight: bodyInsetRight,
      frameCount: frameCount,
      path: path);
}

/// Decodes a cached bubble file once and finds where its picture really is.
///
/// A bubble is drawn around a line of text, so its height is the text's. The
/// server's bubble art is not authored for that: bubble 1008 ("Bubble Frame",
/// VIP1) is a 164x164 square whose frame sits in the middle with about a
/// quarter of the height transparent above and below. Stretching that whole
/// square onto a one-line box (`BoxFit.fill`, what the chat did) squashes the
/// frame into a thin golden line across the text (meow-live-backend#586).
abstract final class BubbleArtLoader {
  /// Alpha at or below this counts as empty when looking for the picture.
  static const int _emptyAlpha = 12;

  /// Alpha from which a pixel counts as solid frame (not glow).
  static const int _solidAlpha = 200;

  /// Share of the painted width that must be solid for a row to be body.
  static const double _bodyCoverage = 0.7;

  static const int _maxEntries = 24;
  static final LinkedHashMap<String, BubbleArt> _cache = LinkedHashMap();
  static final Map<String, Future<BubbleArt?>> _inFlight = {};

  /// Null when the file is unreadable or empty. Animated art is measured on its
  /// first frame (app#174): the body insets keep the text off the ornaments
  /// while the frames play.
  static Future<BubbleArt?> load(String path) {
    final cached = _cache.remove(path);
    if (cached != null) {
      _cache[path] = cached;
      return Future.value(cached);
    }
    return _inFlight[path] ??= _decode(path).whenComplete(() {
      _inFlight.remove(path);
    });
  }

  static Future<BubbleArt?> _decode(String path) async {
    try {
      final bytes = await File(path).readAsBytes();
      final codec = await ui.instantiateImageCodec(bytes);
      final frameCount = codec.frameCount;
      final frame = await codec.getNextFrame();
      codec.dispose();
      final image = frame.image;
      final painted = await _paintedRect(image);
      if (painted == null) {
        image.dispose();
        return null;
      }
      final insets = await _bodyInsets(image, painted);
      final art = BubbleArt(image, painted,
          bodyInsetTop: insets.top,
          bodyInsetBottom: insets.bottom,
          bodyInsetLeft: insets.left,
          bodyInsetRight: insets.right,
          frameCount: frameCount,
          path: path);
      _cache[path] = art;
      while (_cache.length > _maxEntries) {
        _cache.remove(_cache.keys.first);
      }
      return art;
    } catch (_) {
      return null;
    }
  }

  /// A row belongs to the body when most of the painted width is opaque on it;
  /// rows above and below that only carry ornaments. The same test on columns,
  /// counted over the body rows only, finds the left and right edge of the
  /// body. Returns the gaps between the painted bounds and the body.
  static Future<({double top, double bottom, double left, double right})>
      _bodyInsets(ui.Image image, Rect painted) async {
    const none = (top: 0.0, bottom: 0.0, left: 0.0, right: 0.0);
    final data = await image.toByteData(format: ui.ImageByteFormat.rawRgba);
    if (data == null) return none;
    final w = image.width;
    final x0 = painted.left.toInt();
    final x1 = painted.right.toInt();
    final y0 = painted.top.toInt();
    final y1 = painted.bottom.toInt();
    bool solid(int x, int y) =>
        data.getUint8((y * w + x) * 4 + 3) >= _solidAlpha;
    final needRow = (x1 - x0) * _bodyCoverage;
    bool isBodyRow(int y) {
      var opaque = 0;
      for (var x = x0; x < x1; x++) {
        if (solid(x, y)) opaque++;
      }
      return opaque >= needRow;
    }

    var first = -1, last = -1;
    for (var y = y0; y < y1; y++) {
      if (isBodyRow(y)) {
        if (first < 0) first = y;
        last = y;
      }
    }
    if (first < 0) return none;

    final needCol = (last - first + 1) * _bodyCoverage;
    bool isBodyCol(int x) {
      var opaque = 0;
      for (var y = first; y <= last; y++) {
        if (solid(x, y)) opaque++;
      }
      return opaque >= needCol;
    }

    var firstCol = -1, lastCol = -1;
    for (var x = x0; x < x1; x++) {
      if (isBodyCol(x)) {
        if (firstCol < 0) firstCol = x;
        lastCol = x;
      }
    }
    if (firstCol < 0) {
      return (
        top: (first - y0).toDouble(),
        bottom: (y1 - 1 - last).toDouble(),
        left: 0.0,
        right: 0.0,
      );
    }
    return (
      top: (first - y0).toDouble(),
      bottom: (y1 - 1 - last).toDouble(),
      left: (firstCol - x0).toDouble(),
      right: (x1 - 1 - lastCol).toDouble(),
    );
  }

  static Future<Rect?> _paintedRect(ui.Image image) async {
    final data = await image.toByteData(format: ui.ImageByteFormat.rawRgba);
    if (data == null) return null;
    final w = image.width;
    final h = image.height;
    var minX = w, minY = h, maxX = -1, maxY = -1;
    for (var y = 0; y < h; y++) {
      final row = y * w * 4;
      for (var x = 0; x < w; x++) {
        if (data.getUint8(row + x * 4 + 3) > _emptyAlpha) {
          if (x < minX) minX = x;
          if (x > maxX) maxX = x;
          if (y < minY) minY = y;
          if (y > maxY) maxY = y;
        }
      }
    }
    if (maxX < 0) return null;
    return Rect.fromLTRB(
      minX.toDouble(),
      minY.toDouble(),
      (maxX + 1).toDouble(),
      (maxY + 1).toDouble(),
    );
  }

  @visibleForTesting
  static void clearForTest() {
    _cache.clear();
    _inFlight.clear();
  }
}

/// Draws [art] as a frame around [child]: nine-sliced, so a bubble reads as a
/// bubble on one line and on five.
///
/// * Only the painted part of the picture is used (transparent margins are
///   trimmed), so the frame hugs the padded text.
/// * The four corners keep their proportions: they are drawn at the picture's
///   own size, shrunk uniformly only when the box is smaller than the picture.
/// * The stretch is confined to the middle of each edge and the centre.
///
/// The slice depth is a fixed share of the painted picture's shorter side; the
/// server sends text padding, not slice insets, and that share keeps the
/// ornamental corners of the art whole.
class NinePatchBubble extends StatelessWidget {
  const NinePatchBubble({
    super.key,
    required this.art,
    this.child,
    this.width,
    this.margin,
    this.padding,
  });

  /// Share of the painted picture's shorter side kept as an unstretched corner.
  static const double cornerShare = 0.4;

  final BubbleArt art;
  final Widget? child;
  final double? width;
  final EdgeInsetsGeometry? margin;
  final EdgeInsetsGeometry? padding;

  @override
  Widget build(BuildContext context) {
    return Container(
      width: width,
      margin: margin,
      child: CustomPaint(
        painter: _NinePatchPainter(art),
        // The padding is inside the painted area: the frame wraps the padded
        // text, as the stretched picture used to.
        // The server padding is the text inset from the frame's body, so the
        // ornament band between the painted bounds and the body is added on
        // top: without it the first and last lines of a tall message sit on
        // the ornaments, outside the frame (app#144).
        child: Padding(
          padding: (padding ?? EdgeInsets.zero).add(EdgeInsets.only(
            top: art.bodyInsetTop,
            bottom: art.bodyInsetBottom,
            left: art.bodyInsetLeft,
            right: art.bodyInsetRight,
          )),
          child: child,
        ),
      ),
    );
  }
}

class _NinePatchPainter extends CustomPainter {
  _NinePatchPainter(this.art);

  final BubbleArt art;

  @override
  void paint(Canvas canvas, Size size) {
    if (size.isEmpty) return;
    final src = art.painted;
    final cornerSrc = math.min(src.width, src.height) * NinePatchBubble.cornerShare;
    // Corners at their natural size, shrunk uniformly when the box is smaller
    // than the picture (never stretched, never squashed).
    final scale = math.min(
      1.0,
      math.min(size.width / src.width, size.height / src.height),
    );
    final corner = cornerSrc * scale;

    final sx = [src.left, src.left + cornerSrc, src.right - cornerSrc, src.right];
    final sy = [src.top, src.top + cornerSrc, src.bottom - cornerSrc, src.bottom];
    final dx = [0.0, corner, size.width - corner, size.width];
    final dy = [0.0, corner, size.height - corner, size.height];

    final paint = Paint()
      ..filterQuality = FilterQuality.medium
      ..isAntiAlias = true;
    for (var row = 0; row < 3; row++) {
      for (var col = 0; col < 3; col++) {
        canvas.drawImageRect(
          art.image,
          Rect.fromLTRB(sx[col], sy[row], sx[col + 1], sy[row + 1]),
          Rect.fromLTRB(dx[col], dy[row], dx[col + 1], dy[row + 1]),
          paint,
        );
      }
    }
  }

  @override
  bool shouldRepaint(_NinePatchPainter old) => old.art != art;
}

/// Loads the art for [filePath] and draws the bubble; until it is ready, or
/// when the file cannot be read, [fallback] is shown. Animated art plays inside
/// the same nine-slice, sized by the insets of its first frame.
class NinePatchBubbleFrame extends StatefulWidget {
  const NinePatchBubbleFrame({
    super.key,
    required this.filePath,
    required this.fallback,
    this.child,
    this.width,
    this.margin,
    this.padding,
  });

  final String filePath;
  final Widget? child;
  final double? width;
  final EdgeInsetsGeometry? margin;
  final EdgeInsetsGeometry? padding;

  /// Drawn while loading and when the art cannot be nine-sliced.
  final WidgetBuilder fallback;

  @override
  State<NinePatchBubbleFrame> createState() => _NinePatchBubbleFrameState();
}

class _NinePatchBubbleFrameState extends State<NinePatchBubbleFrame> {
  BubbleArt? _art;
  bool _unusable = false;

  ui.Codec? _codec;
  ui.Image? _frame;
  Timer? _timer;
  int _shown = 0;

  @override
  void initState() {
    super.initState();
    _load();
  }

  @override
  void dispose() {
    _stop();
    _frame?.dispose();
    _frame = null;
    super.dispose();
  }

  void _stop() {
    _timer?.cancel();
    _timer = null;
    _codec?.dispose();
    _codec = null;
    _shown = 0;
  }

  Future<void> _play(BubbleArt art) async {
    final path = widget.filePath;
    try {
      final bytes = await File(path).readAsBytes();
      final codec = await ui.instantiateImageCodec(bytes);
      if (!mounted || path != widget.filePath) {
        codec.dispose();
        return;
      }
      _codec = codec;
      await _next(codec);
    } catch (_) {
      // The first frame stays on screen.
    }
  }

  Future<void> _next(ui.Codec codec) async {
    final frame = await codec.getNextFrame();
    if (!mounted || codec != _codec) {
      frame.image.dispose();
      return;
    }
    final old = _frame;
    setState(() => _frame = frame.image);
    if (old != null) {
      WidgetsBinding.instance.addPostFrameCallback((_) => old.dispose());
    }
    _shown++;
    final loops = codec.repetitionCount;
    if (loops >= 0 && _shown >= codec.frameCount * (loops + 1)) return;
    final wait = frame.duration < const Duration(milliseconds: 20)
        ? const Duration(milliseconds: 100)
        : frame.duration;
    _timer = Timer(wait, () => _next(codec));
  }

  @override
  void didUpdateWidget(NinePatchBubbleFrame old) {
    super.didUpdateWidget(old);
    if (old.filePath != widget.filePath) {
      _stop();
      _frame?.dispose();
      _frame = null;
      _art = null;
      _unusable = false;
      _load();
    }
  }

  Future<void> _load() async {
    final path = widget.filePath;
    final art = await BubbleArtLoader.load(path);
    if (!mounted || path != widget.filePath) return;
    setState(() {
      _art = art;
      _unusable = art == null;
    });
    if (art != null && art.isAnimated) _play(art);
  }

  @override
  Widget build(BuildContext context) {
    if (_unusable) return widget.fallback(context);
    final art = _art;
    if (art == null) {
      // Loading: the text alone, never the picture stretched the old way for a
      // frame (that is the thin line this widget exists to remove).
      return Container(
        width: widget.width,
        margin: widget.margin,
        padding: widget.padding,
        child: widget.child,
      );
    }
    final frame = _frame;
    return NinePatchBubble(
      art: frame == null ? art : art.withImage(frame),
      width: widget.width,
      margin: widget.margin,
      padding: widget.padding,
      child: widget.child,
    );
  }
}

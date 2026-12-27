import 'dart:js_interop';
import 'dart:ui_web' as ui_web;

import 'package:flutter/widgets.dart';
import 'package:web/web.dart' as web;

Widget buildAlphaWebView({
  required String url,
  double? width,
  double? height,
  bool loop = false,
  VoidCallback? onCompleted,
  VoidCallback? detectError,
}) =>
    _AlphaWebView(
      url: url,
      width: width,
      height: height,
      loop: loop,
      onCompleted: onCompleted,
      detectError: detectError,
    );

/// Composites an alpha-packed mp4 (colour half + greyscale mask half) on a
/// canvas: draw the colour half, then `destination-in` the mask half, so
/// only the main shape is visible over the room. Muted + playsInline so
/// iOS Safari autoplays it.
class _AlphaWebView extends StatefulWidget {
  final String url;
  final double? width;
  final double? height;
  final bool loop;
  final VoidCallback? onCompleted;
  final VoidCallback? detectError;

  const _AlphaWebView({
    required this.url,
    this.width,
    this.height,
    this.loop = false,
    this.onCompleted,
    this.detectError,
  });

  @override
  State<_AlphaWebView> createState() => _AlphaWebViewState();
}

class _AlphaWebViewState extends State<_AlphaWebView> {
  static int _nextId = 0;
  late final String _viewType = 'happy-live-alpha-${_nextId++}';
  web.HTMLVideoElement? _video;
  web.HTMLCanvasElement? _canvas;
  int _raf = 0;
  bool _disposed = false;
  bool _completed = false;
  // Which half carries colour; the mask is the other. Detected from the
  // first frame's saturation, defaulting to colour-left.
  bool _colourLeft = true;
  bool _detected = false;

  @override
  void initState() {
    super.initState();
    ui_web.platformViewRegistry.registerViewFactory(_viewType, (int viewId) {
      final canvas = web.HTMLCanvasElement()
        ..style.width = '100%'
        ..style.height = '100%'
        ..style.objectFit = 'contain'
        ..style.objectPosition = 'bottom'
        ..style.pointerEvents = 'none';
      _canvas = canvas;
      _start();
      return canvas;
    });
  }

  void _start() {
    final video = web.HTMLVideoElement()
      ..src = widget.url
      ..muted = true
      ..playsInline = true
      ..loop = widget.loop
      ..preload = 'auto'
      ..crossOrigin = 'anonymous';
    _video = video;
    video.addEventListener(
      'loadedmetadata',
      (web.Event _) {
        final canvas = _canvas;
        if (canvas == null || video.videoWidth == 0) return;
        canvas.width = video.videoWidth ~/ 2;
        canvas.height = video.videoHeight;
      }.toJS,
    );
    video.addEventListener(
      'ended',
      (web.Event _) {
        if (_completed || widget.loop) return;
        _completed = true;
        widget.onCompleted?.call();
      }.toJS,
    );
    video.addEventListener(
      'error',
      (web.Event _) {
        if (!_completed) {
          _completed = true;
          widget.detectError?.call();
          widget.onCompleted?.call();
        }
      }.toJS,
    );
    // Muted before play, or iOS Safari refuses the clip (it has audio).
    video.muted = true;
    video.play().toDart.catchError((_) {
      if (!_completed) {
        _completed = true;
        widget.detectError?.call();
        widget.onCompleted?.call();
      }
      return null;
    });
    _frame();
  }

  void _frame() {
    if (_disposed) return;
    _draw();
    _raf = web.window.requestAnimationFrame((num _) {
      _frame();
    }.toJS);
  }

  void _draw() {
    final video = _video;
    final canvas = _canvas;
    if (video == null || canvas == null) return;
    final w = video.videoWidth;
    final h = video.videoHeight;
    if (w == 0 || h == 0 || video.readyState < 2) return;
    if (canvas.width != w ~/ 2) {
      canvas.width = w ~/ 2;
      canvas.height = h;
    }
    final ctx = canvas.context2D;
    final half = w / 2;
    if (!_detected) {
      _detected = true;
      _colourLeft = _detectColourLeft(video, w, h);
    }
    final colourX = _colourLeft ? 0 : half;
    final maskX = _colourLeft ? half : 0;
    ctx.globalCompositeOperation = 'source-over';
    ctx.clearRect(0, 0, half, h);
    ctx.drawImage(video, colourX, 0, half, h, 0, 0, half, h);
    ctx.globalCompositeOperation = 'destination-in';
    ctx.drawImage(video, maskX, 0, half, h, 0, 0, half, h);
    ctx.globalCompositeOperation = 'source-over';
  }

  /// The mask half is greyscale; the colour half is not. Sample both.
  bool _detectColourLeft(web.HTMLVideoElement video, int w, int h) {
    try {
      final probe = web.HTMLCanvasElement()
        ..width = 32
        ..height = 32;
      final ctx = probe.context2D;
      ctx.drawImage(video, 0, 0, w, h, 0, 0, 32, 32);
      final data = ctx.getImageData(0, 0, 32, 32).data.toDart;
      double saturation(int x0) {
        var total = 0.0;
        var count = 0;
        for (var y = 0; y < 32; y++) {
          for (var x = x0; x < x0 + 16; x++) {
            final i = (y * 32 + x) * 4;
            final r = data[i], g = data[i + 1], b = data[i + 2];
            final mx = [r, g, b].reduce((a, b) => a > b ? a : b);
            final mn = [r, g, b].reduce((a, b) => a < b ? a : b);
            total += mx - mn;
            count++;
          }
        }
        return count == 0 ? 0 : total / count;
      }

      return saturation(0) >= saturation(16);
    } catch (_) {
      // Tainted canvas (no CORS): colour-left is the packed layout the
      // owner's gift uses; compositing itself still displays.
      return true;
    }
  }

  @override
  void dispose() {
    _disposed = true;
    web.window.cancelAnimationFrame(_raf);
    final video = _video;
    if (video != null) {
      video.pause();
      video.removeAttribute('src');
      video.load();
    }
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final width = widget.width ?? MediaQuery.of(context).size.width;
    return SizedBox(
      width: width,
      height: widget.height ?? width,
      child: HtmlElementView(viewType: _viewType),
    );
  }
}

import 'package:flutter/widgets.dart';

import 'alpha_web_view_stub.dart'
    if (dart.library.js_interop) 'alpha_web_view_web.dart' as impl;

/// Alpha-packed mp4 on the web: colour and mask side by side, composited so
/// only the main shape shows. The native alpha player has no web build, so
/// without this an alpha gift on iPhone Safari either drew nothing (routed
/// to the alpha player) or drew colour and white mask as two shapes (routed
/// to the plain mp4 player).
class AlphaWebView extends StatelessWidget {
  final String url;
  final double? width;
  final double? height;
  final bool loop;
  final VoidCallback? onCompleted;
  final VoidCallback? detectError;

  const AlphaWebView({
    super.key,
    required this.url,
    this.width,
    this.height,
    this.loop = false,
    this.onCompleted,
    this.detectError,
  });

  @override
  Widget build(BuildContext context) => impl.buildAlphaWebView(
        url: url,
        width: width,
        height: height,
        loop: loop,
        onCompleted: onCompleted,
        detectError: detectError,
      );
}

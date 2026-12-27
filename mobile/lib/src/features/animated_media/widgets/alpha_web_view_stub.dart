import 'package:flutter/widgets.dart';

/// Non-web: the native alpha player draws the clip; this is never mounted.
Widget buildAlphaWebView({
  required String url,
  double? width,
  double? height,
  bool loop = false,
  VoidCallback? onCompleted,
  VoidCallback? detectError,
}) =>
    const SizedBox.shrink();

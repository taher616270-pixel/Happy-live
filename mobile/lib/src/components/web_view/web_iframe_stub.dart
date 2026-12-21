import 'package:flutter/widgets.dart';

/// Non-web placeholder: never built (the WebView serves native).
class WebIframe extends StatelessWidget {
  const WebIframe({
    super.key,
    required this.url,
    required this.reloadToken,
    required this.onMessage,
    required this.onLoaded,
  });

  final String url;
  final int reloadToken;
  final void Function(String message) onMessage;
  final VoidCallback onLoaded;

  @override
  Widget build(BuildContext context) => const SizedBox.shrink();
}

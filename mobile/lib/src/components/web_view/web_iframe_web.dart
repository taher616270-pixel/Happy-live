import 'dart:js_interop';
import 'dart:ui_web' as ui_web;

import 'package:flutter/widgets.dart';
import 'package:web/web.dart' as web;

/// An iframe showing [url], forwarding the page's `window.postMessage`
/// strings to [onMessage] — but only from the iframe's own origin, which
/// the browser itself reports, so a message cannot claim another page.
/// The caller still runs its trusted-page + command guards on each one.
class WebIframe extends StatefulWidget {
  const WebIframe({
    super.key,
    required this.url,
    required this.reloadToken,
    required this.onMessage,
    required this.onLoaded,
  });

  final String url;

  /// Bump to reload the page (the retry button).
  final int reloadToken;
  final void Function(String message) onMessage;
  final VoidCallback onLoaded;

  @override
  State<WebIframe> createState() => _WebIframeState();
}

class _WebIframeState extends State<WebIframe> {
  static int _nextId = 0;
  late final String _viewType = 'happy-live-iframe-${_nextId++}';
  web.HTMLIFrameElement? _iframe;
  JSFunction? _messageListener;

  String get _origin {
    final uri = Uri.tryParse(widget.url);
    if (uri == null || uri.host.isEmpty) return '';
    return uri.origin;
  }

  @override
  void initState() {
    super.initState();
    ui_web.platformViewRegistry.registerViewFactory(_viewType, (int viewId) {
      final iframe = web.HTMLIFrameElement()
        ..src = widget.url
        ..style.border = 'none'
        ..style.width = '100%'
        ..style.height = '100%'
        ..allow = 'autoplay; encrypted-media; fullscreen; microphone; camera';
      iframe.addEventListener(
        'load',
        (web.Event _) {
          widget.onLoaded();
        }.toJS,
      );
      _iframe = iframe;
      return iframe;
    });
    _messageListener = (web.MessageEvent event) {
      if (event.origin != _origin) return;
      final data = event.data;
      if (data is JSString) widget.onMessage(data.toDart);
    }.toJS;
    web.window.addEventListener('message', _messageListener);
  }

  @override
  void didUpdateWidget(covariant WebIframe oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (widget.reloadToken != oldWidget.reloadToken ||
        widget.url != oldWidget.url) {
      _iframe?.src = widget.url;
    }
  }

  @override
  void dispose() {
    final listener = _messageListener;
    if (listener != null) {
      web.window.removeEventListener('message', listener);
    }
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => HtmlElementView(viewType: _viewType);
}

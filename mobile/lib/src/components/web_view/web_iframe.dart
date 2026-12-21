/// The in-app web page on web: an iframe (webview_flutter has no web
/// implementation). Native keeps the real WebView; this is only built
/// when kIsWeb.
library;

export 'web_iframe_stub.dart'
    if (dart.library.js_interop) 'web_iframe_web.dart';

// A fake WebViewPlatform and wake lock for tests that open a real game page. The controller records the url it loads
// and the game's JavaScript channels, so a test can call the game's closeGame.

import 'package:flutter/material.dart';
import 'package:wakelock_plus/wakelock_plus.dart';
import 'package:wakelock_plus_platform_interface/wakelock_plus_platform_interface.dart';
import 'package:webview_flutter_platform_interface/webview_flutter_platform_interface.dart';

class _Nav extends PlatformNavigationDelegate {
  _Nav(super.params) : super.implementation();
  PageEventCallback? finished;
  WebResourceErrorCallback? failed;
  @override
  Future<void> setOnPageFinished(PageEventCallback c) async => finished = c;
  @override
  Future<void> setOnWebResourceError(WebResourceErrorCallback c) async => failed = c;
  @override
  Future<void> setOnPageStarted(PageEventCallback c) async {}
  @override
  Future<void> setOnProgress(ProgressCallback c) async {}
  @override
  Future<void> setOnNavigationRequest(NavigationRequestCallback c) async {}
  @override
  Future<void> setOnHttpError(HttpResponseErrorCallback c) async {}
  @override
  Future<void> setOnUrlChange(UrlChangeCallback c) async {}
  @override
  Future<void> setOnHttpAuthRequest(HttpAuthRequestCallback c) async {}
  @override
  Future<void> setOnSSlAuthError(SslAuthErrorCallback c) async {}
}

class FakeGameController extends PlatformWebViewController {
  FakeGameController(super.params) : super.implementation();
  final loads = <Uri>[];
  final channels = <String, void Function(JavaScriptMessage)>{};

  _Nav? _nav;

  /// The web view says the page is drawn.
  void finishPage() => _nav!.finished!('https://g.example');

  /// The web view says a load failed: the page itself, or one file of it.
  void failLoad({bool page = true, int code = -2}) => _nav!.failed!(
        WebResourceError(errorCode: code, description: 'x', errorType: WebResourceErrorType.hostLookup, isForMainFrame: page),
      );

  /// The game page clears the web view's cache when it is disposed.
  int cacheClears = 0;

  @override
  Future<void> setJavaScriptMode(JavaScriptMode m) async {}
  @override
  Future<void> setBackgroundColor(Color c) async {}
  @override
  Future<void> addJavaScriptChannel(JavaScriptChannelParams p) async => channels[p.name] = p.onMessageReceived;
  @override
  Future<void> setPlatformNavigationDelegate(PlatformNavigationDelegate d) async => _nav = d as _Nav;
  @override
  Future<void> loadRequest(LoadRequestParams p) async => loads.add(p.uri);
  @override
  Future<void> runJavaScript(String js) async {}
  @override
  Future<void> clearCache() async => cacheClears++;
}

class FakeGameWeb extends WebViewPlatform {
  final controllers = <FakeGameController>[];
  @override
  PlatformNavigationDelegate createPlatformNavigationDelegate(PlatformNavigationDelegateCreationParams p) => _Nav(p);
  @override
  PlatformWebViewController createPlatformWebViewController(PlatformWebViewControllerCreationParams p) {
    final c = FakeGameController(p);
    controllers.add(c);
    return c;
  }

  @override
  PlatformWebViewWidget createPlatformWebViewWidget(PlatformWebViewWidgetCreationParams p) => _Widget(p);
}

class _Widget extends PlatformWebViewWidget {
  _Widget(super.params) : super.implementation();
  @override
  Widget build(BuildContext context) => const SizedBox.expand(key: ValueKey('fake_game_web_view'));
}

class _Wakelock extends WakelockPlusPlatformInterface {
  bool on = false;
  @override
  Future<void> toggle({required bool enable}) async => on = enable;
  @override
  Future<bool> get enabled async => on;
}

/// Installs a fake web platform and a quiet wake lock; returns the platform, whose controllers are the opened games.
FakeGameWeb installFakeGameWeb() {
  final web = FakeGameWeb();
  WebViewPlatform.instance = web;
  final wakelock = _Wakelock();
  WakelockPlusPlatformInterface.instance = wakelock;
  wakelockPlusPlatformInstance = wakelock;
  return web;
}

import 'package:flutter/gestures.dart';
import 'package:general/src/components/web_view/open_event_page.dart';
import 'package:general/src/components/web_view/web_view_bridge.dart';
import 'package:general/src/components/web_view/web_iframe.dart';
import 'package:general/src/components/web_view/web_view_load.dart';
import 'package:general/src/core/index.dart';
import 'package:webview_flutter/webview_flutter.dart';
import 'package:webview_flutter_android/webview_flutter_android.dart';

class WebViewEvents extends StatefulWidget {
  final String url;
  final String type;
  final bool needLoading;
  final WebViewController? preloadedController;

  const WebViewEvents({
    required this.url,
    super.key,
    this.type = "events",
    this.needLoading = true,
    this.preloadedController,
  });

  @override
  WebViewEventsState createState() => WebViewEventsState();
}

class WebViewEventsState extends State<WebViewEvents>
    with AutomaticKeepAliveClientMixin {
  WebViewController? _controller;
  late final WebViewLoadState _load = WebViewLoadState(loaded: widget.preloadedController != null);
  static const platform = MethodChannel('file_picker_channel');

  @override
  bool get wantKeepAlive => true;

  @override
  void initState() {
    super.initState();
    if (kIsWeb) {
      // No WebView on web: the page is an iframe (see WebIframe). The nonce
      // is minted here and the iframe only forwards messages whose browser-
      // reported origin is the page's own, so the bridge guards below run
      // exactly as on native.
      _nonce = WebViewBridge.newNonce();
      return;
    }
    if (widget.preloadedController != null) {
      _controller = widget.preloadedController;
      _controller
        ?..addJavaScriptChannel('AppChannel', onMessageReceived: (message) => _onAppMessage(message.message))
        ..setNavigationDelegate(_delegate());
      _setupAndroid();
    } else {
      _initWebView();
    }
  }

  /// The token of the page load that is up; only a trusted page gets one, and a new page start drops it.
  String? _nonce;

  bool _isOwnPage(String url) {
    final uri = Uri.tryParse(url);
    return uri != null && isOwnServerPage(uri);
  }

  void _injectListener(String url) {
    if (!WebViewBridge.isTrustedPage(url)) return;
    final nonce = _nonce = WebViewBridge.newNonce();
    _controller?.runJavaScript(WebViewBridge.listenerScript(nonce));
  }

  /// A message the page posted to the app. It must carry this page load's token, and the page the web view is on is read
  /// here, on the Dart side, after any redirect; a page that is not the app's own server (or an allowlisted host) is ignored.
  Future<void> _onAppMessage(String data) async {
    final nonce = _nonce;
    final page = await _controller?.currentUrl();
    final ran = WebViewBridge.handleAppMessage(data, nonce: nonce, pageUrl: page, openProfile: _openUserProfile, closePage: _close);
    Methods.printLog(ran ? 'Received a web message' : 'Ignored a web message');
  }

  /// Pops the page; completes when the page has finished leaving (its route's closing transition), so what a command opens next goes over the
  /// screen underneath. A hung transition does not hold anything for long.
  Future<void> _close() async {
    if (!mounted) return;
    final route = ModalRoute.of(context);
    Navigator.of(context).pop();
    if (route != null) {
      await route.completed.timeout(const Duration(seconds: 2), onTimeout: () => null);
    }
  }

  /// The phone's back: inside the page when it has history, else the page closes.
  Future<void> _onBack() async {
    if (kIsWeb) {
      // A cross-origin iframe's history is not ours to walk; back closes.
      _close();
      return;
    }
    final controller = _controller;
    if (controller != null && await controller.canGoBack()) {
      await controller.goBack();
      return;
    }
    _close();
  }

  void _readPageResult(String url) {
    _controller?.runJavaScriptReturningResult('document.body.innerHTML').then((element) {
      final dynamic result = element;
      if (result == null || !mounted) return;
      WebViewBridge.pageResult(context, url, result.toString().toLowerCase());
    });
  }

  NavigationDelegate _delegate() => NavigationDelegate(
        onPageStarted: (String url) {
          _nonce = null;
          _load.started();
        },
        onProgress: _load.onProgress,
        onPageFinished: (String url) {
          _load.finished();
          _injectListener(url);
          _injectFont();
          if (_isOwnPage(url)) _readPageResult(url);
        },
        onWebResourceError: (WebResourceError error) {
          if (error.isForMainFrame ?? false) _load.fail();
        },
        onNavigationRequest: (NavigationRequest request) {
          if (_isOwnPage(request.url)) _readPageResult(request.url);
          return NavigationDecision.navigate;
        },
      );

  /// After the page is shown, never before it.
  void _injectFont() {
    _controller?.runJavaScript('''
      const link = document.createElement('link');
      link.href = "https://fonts.googleapis.com/css2?family=Tajawal&display=swap";
      link.rel = "stylesheet";
      document.head.appendChild(link);
      const style = document.createElement('style');
      style.innerHTML = '* { font-family: "Tajawal", sans-serif !important; }';
      document.head.appendChild(style);
    ''');
  }

  void _initWebView() {
    _controller = WebViewController()
      ..setJavaScriptMode(JavaScriptMode.unrestricted)
      ..addJavaScriptChannel('AppChannel', onMessageReceived: (message) => _onAppMessage(message.message))
      ..setBackgroundColor(Colors.transparent)
      ..setNavigationDelegate(_delegate());
    _setupAndroid();
    _controller!.loadRequest(Uri.parse(withAppLook(widget.url)));
  }

  int _iframeReloads = 0;

  void _retry() {
    _load.started();
    if (kIsWeb) {
      setState(() => _iframeReloads++);
      return;
    }
    _controller?.loadRequest(Uri.parse(withAppLook(widget.url)));
  }

  /// A message the iframe page posted, already origin-checked by WebIframe.
  void _onIframeMessage(String data) {
    final nonce = _nonce;
    if (nonce == null) return;
    final ran = WebViewBridge.handleAppMessage(
      '$nonce|$data',
      nonce: nonce,
      pageUrl: widget.url,
      openProfile: _openUserProfile,
      closePage: _close,
    );
    Methods.printLog(ran ? 'Received a web message' : 'Ignored a web message');
  }

  void _setupAndroid() {
    if (_controller?.platform is AndroidWebViewController) {
      _setupAndroidWebView(_controller?.platform as AndroidWebViewController);
    }
  }

  void _setupAndroidWebView(AndroidWebViewController androidController) {
    androidController.setMediaPlaybackRequiresUserGesture(false);
    androidController.setOnShowFileSelector(_androidFilePicker);
  }

  Future<List<String>> _androidFilePicker(FileSelectorParams params) async {
    try {
      final String? contentUri = await platform.invokeMethod('pickFile');

      if (contentUri != null && contentUri.isNotEmpty) {
        debugPrint('Content URI from native: $contentUri');
        return [contentUri];
      }

      return [];
    } catch (e) {
      debugPrint('Error picking file: $e');
      return [];
    }
  }

  @override
  void dispose() {
    _load.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    super.build(context);
    return PopScope(
      canPop: false,
      onPopInvokedWithResult: (didPop, _) {
        if (!didPop) _onBack();
      },
      child: AppScaffold(
      showAppBar: false,
      backgroundColor: ColorManager.scaffoldBgAlt,
      body: SafeArea(
        child: Stack(
          children: [
            if (kIsWeb)
              WebIframe(
                url: withAppLook(widget.url),
                reloadToken: _iframeReloads,
                onMessage: _onIframeMessage,
                onLoaded: _load.finished,
              )
            else
              WebViewWidget(
                controller: _controller!,
              // Claim gestures eagerly so the page scrolls even when this
              // webview sits inside scrollables (bottom sheet / TabBarView) —
              // without this the ancestors win the arena and vertical
              // scrolling inside the page dies.
                gestureRecognizers: const {
                  Factory<EagerGestureRecognizer>(EagerGestureRecognizer.new),
                },
              ),
            if (widget.needLoading) WebViewLoadOverlay(state: _load, onRetry: _retry),
          ],
        ),
      ),
      ),
    );
  }
}

void _openUserProfile(String userId) {
  final context = SafeNavigator.context;
  if (context == null) return;
  Methods().userProfileNavigator(
    context: context,
    userId: userId,
  );
}

import 'dart:async';
import 'dart:math';

import 'package:flutter/widgets.dart';
import 'package:general/src/components/web_view/open_event_page.dart';

/// What a page loaded in `WebViewEvents` can ask the app to do that only a
/// feature knows how to do.
///
/// The web view is a core shell — the router and the live room's events sheet
/// both open it — but opening an agency or refreshing the wallet is feature
/// code. Each feature installs its handler from its `FeatureModule`'s
/// `registerDependencies`, which runs inside `DependencyInjectionService.init()`
/// before `runApp`, so every handler is in place before any web view exists.
/// A handler left unset (its feature absent from the build) makes that message
/// a no-op.
class WebViewBridge {
  WebViewBridge._();

  /// The message a page posts (`window.postMessage('close_page', '*')`) to close itself: a page opened alone in the web view has no history to go back to.
  /// Same guards as `open_profile:`: this page load's nonce and a trusted page.
  static const String closePageMessage = 'close_page';

  static final Map<String, FutureOr<void> Function(String argument)> _commands = {};

  /// A message of the form `<prefix><argument>` from the page (`prefix` ends with
  /// the colon). The feature that knows what to do installs the handler.
  ///
  /// [closesPage]: the page closes first and the handler runs after it, for a command that opens something over the screen the page was
  /// on (the page must not stay on top, and closing it after would close what the command opened).
  ///
  /// A handler of such a command may return a Future: while it runs, the same command from the page (a double tap on its button) is ignored
  /// whole, so the page is closed once and the command runs once.
  static void command(String prefix, FutureOr<void> Function(String argument) handler, {bool closesPage = false}) {
    _commands[prefix] = handler;
    if (closesPage) {
      _closingCommands.add(prefix);
    } else {
      _closingCommands.remove(prefix);
    }
  }

  static final Set<String> _closingCommands = {};

  /// The closing commands whose handler is still running.
  static final Set<String> _running = {};

  static Future<void> _pageClosed = Future<void>.value();

  /// Completes when the page the last closing command closed is gone (its route finished leaving), so a handler opens what it opens over the
  /// screen underneath and not under the page's closing transition.
  static Future<void> get pageClosed => _pageClosed;

  static String? _closingPrefixOf(String message) {
    for (final p in _closingCommands) {
      if (message.startsWith(p) && _commands.containsKey(p)) return p;
    }
    return null;
  }

  static final Set<String> _trustedHosts = {};

  /// Another host (besides this app's own server) whose pages may send commands: an https page of exactly this host.
  static void trustHost(String host) {
    final h = host.trim().toLowerCase();
    if (h.isNotEmpty) _trustedHosts.add(h);
  }

  /// Whether the page the web view is on now may send commands: https, and the host of this app's own server
  /// ([baseUrl] defaults to the API base) or one added with [trustHost]. `file:`, `data:`, `about:`, http, no page at all: no.
  static bool isTrustedPage(String? pageUrl, {String? baseUrl}) {
    final uri = pageUrl == null ? null : Uri.tryParse(pageUrl);
    if (uri == null || !uri.isScheme('https') || uri.host.isEmpty || uri.userInfo.isNotEmpty) return false;
    if (isOwnServerPage(uri, baseUrl: baseUrl)) return true;
    return uri.port == 443 && _trustedHosts.contains(uri.host.toLowerCase());
  }

  /// Runs the command the message starts with, only when [pageUrl] (the page the web view is on, read on the Dart side)
  /// is trusted; false when the page is not trusted or no feature installed the command.
  static bool run(String message, {required String? pageUrl, String? baseUrl}) {
    if (!isTrustedPage(pageUrl, baseUrl: baseUrl)) return false;
    for (final entry in _commands.entries) {
      if (message.startsWith(entry.key)) {
        final closing = _closingCommands.contains(entry.key);
        if (closing && _running.contains(entry.key)) return false;
        final result = entry.value(message.split(':').last.trim());
        if (closing && result is Future<void>) {
          _running.add(entry.key);
          result.whenComplete(() => _running.remove(entry.key));
        }
        return true;
      }
    }
    return false;
  }

  /// A fresh random token for one page load; the page's listener (in its own closure) puts it in front of every message.
  static String newNonce([Random? random]) {
    final r = random ?? Random.secure();
    return List.generate(16, (_) => r.nextInt(256).toRadixString(16).padLeft(2, '0')).join();
  }

  /// The message inside `nonce|message`, or null when [nonce] is unset or the raw text does not start with exactly it.
  static String? unwrap(String raw, String? nonce) {
    if (nonce == null || nonce.isEmpty) return null;
    final i = raw.indexOf('|');
    if (i <= 0 || raw.substring(0, i) != nonce) return null;
    return raw.substring(i + 1);
  }

  /// The script injected once per finished page that is trusted: it forwards `window.postMessage` messages of the
  /// page's own origin, prefixed with [nonce] that only this closure holds.
  static String listenerScript(String nonce) => """
(function () {
  const nonce = '$nonce';
  window.addEventListener('message', (event) => {
    if (event.data && event.origin === window.location.origin) {
      const msg = event.data.toString();
      if (${jsCondition('msg')}) {
        AppChannel.postMessage(nonce + '|' + msg);
      }
    }
  });
})();
""";

  /// What happens to a raw `AppChannel` message: it must carry this page load's [nonce] and the page the web view is on
  /// ([pageUrl], read on the Dart side) must be trusted. `open_profile:` goes to [openProfile]; any other message to the
  /// installed command. True when something ran.
  static bool handleAppMessage(
    String raw, {
    required String? nonce,
    required String? pageUrl,
    required void Function(String userId) openProfile,
    FutureOr<void> Function()? closePage,
    String? baseUrl,
  }) {
    if (!isTrustedPage(pageUrl, baseUrl: baseUrl)) return false;
    final message = unwrap(raw, nonce);
    if (message == null) return false;
    if (message == closePageMessage) {
      if (closePage == null) return false;
      closePage();
      return true;
    }
    if (message.startsWith('open_profile:')) {
      openProfile(message.split(':').last.trim());
      return true;
    }
    final closing = _closingPrefixOf(message);
    if (closing != null) {
      // The same closing command again while its handler still runs (a double tap): not another close of the page, which would close the
      // screen under it.
      if (_running.contains(closing)) return false;
      if (closePage != null) {
        final closed = closePage();
        _pageClosed = closed is Future<void> ? closed : Future<void>.value();
      }
    }
    return run(message, pageUrl: pageUrl, baseUrl: baseUrl);
  }

  /// The JavaScript condition that lets a message through to the app: the
  /// profile opener and every installed command.
  static String jsCondition(String variable) => [
        "$variable === '$closePageMessage'",
        ...[
          'open_profile:',
          ..._commands.keys,
        ].map((p) => "$variable.startsWith('$p')"),
      ].join(' || ');

  /// Test seam.
  static void clearCommands() {
    _commands.clear();
    _closingCommands.clear();
    _running.clear();
    _pageClosed = Future<void>.value();
    _pageResults.clear();
    _trustedHosts.clear();
  }

  static final List<bool Function(BuildContext context, String url, String html)>
      _pageResults = [];

  /// A feature that reads the result the app's own server shows in a page (a payment, an order
  /// form). Handlers run in order until one returns true.
  static void onPageResult(
          bool Function(BuildContext context, String url, String html) handler) =>
      _pageResults.add(handler);

  /// The finished page of the app's own server, with its text content.
  static void pageResult(BuildContext context, String url, String html, {String? baseUrl}) {
    final uri = Uri.tryParse(url);
    if (uri == null || !isOwnServerPage(uri, baseUrl: baseUrl)) return;
    for (final handler in _pageResults) {
      if (handler(context, url, html)) return;
    }
  }
}

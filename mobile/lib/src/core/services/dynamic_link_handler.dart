import 'dart:async';
import 'dart:convert';
import 'dart:developer';
import 'package:app_links/app_links.dart';
import 'package:general/src/app_modules.dart';
import 'package:general/src/core/base/deep_link_handler.dart';
import 'package:general/src/core/base/first_info_gate.dart';
import 'package:general/src/core/index.dart';

final class DynamicLinkHandler {
  DynamicLinkHandler._();

  static final instance = DynamicLinkHandler._();

  final _appLinks = AppLinks();
  Uri? _lastProcessedUri;
  StreamSubscription<Uri?>? _linkSubscription;

  /// Every deep link the app knows how to open, contributed by the features
  /// themselves through `DeepLinkProvider`. `core` keeps only the transport
  /// half of this file (listen, unwrap `?data=`, decode the envelope) and hands
  /// the rest to whichever feature claims the link — so deleting a feature
  /// deletes its link branch with it.
  List<DeepLinkHandler> get _handlers => appModules
      .whereType<DeepLinkProvider>()
      .expand((module) => module.deepLinkHandlers)
      .toList(growable: false);

  /// Replaced in tests. The default is app_links' stream, whose FIRST listener
  /// is also handed the link the app was launched with (cold start).
  @visibleForTesting
  Stream<Uri> Function()? linkStreamFactory;

  Future<void> initialize() async {
    _linkSubscription?.cancel();
    _linkSubscription = (linkStreamFactory?.call() ?? _appLinks.uriLinkStream).listen(
      (Uri? initialLink) {
        if (initialLink != null) {
          _handleLinkData(initialLink);
        }
      },
      onError: (error) {},
    );
  }

  void dispose() {
    _linkSubscription?.cancel();
    _linkSubscription = null;
  }

  /// Whether a link subscription is currently open. Lets a test prove that a
  /// layout shell actually subscribes (and unsubscribes) instead of only
  /// looking like it does.
  @visibleForTesting
  bool get isListening => _linkSubscription != null;

  /// Records [data] as the link being processed and reports whether the SAME
  /// URI was already the last one processed.
  ///
  /// Read-then-write, in that order: the comparison comes before the
  /// assignment, so a fresh link is never reported as a repeat.
  @visibleForTesting
  bool markProcessed(Uri data) {
    final bool isRepeat = _lastProcessedUri == data;
    _lastProcessedUri = data;
    return isRepeat;
  }

  void _handleLinkData(Uri data) async {
    final bool isRepeat = markProcessed(data);
    final String? encodedData = data.queryParameters['data'];

    if (encodedData != null) {
      try {
        // Every other link belongs to a feature. Prefixed links (`item_`,
        // `code_`, ...) decode their own tail, so they
        // get first refusal on the raw payload.
        if (await _dispatch(DeepLink(
          uri: data,
          payload: encodedData,
          isRepeatOfLastProcessedUri: isRepeat,
        ))) {
          return;
        }

        // Nothing claimed a prefix: the payload is a base64url + JSON envelope.
        // It is decoded here rather than inside a handler so a malformed
        // payload still reaches the catch below, exactly as it used to.
        final String decodedData = utf8.decode(base64Url.decode(encodedData));
        final Map<String, dynamic> parsedData = jsonDecode(decodedData);

        await _dispatch(DeepLink(
          uri: data,
          payload: encodedData,
          envelope: parsedData,
          isRepeatOfLastProcessedUri: isRepeat,
        ));
      } catch (error, stackTrace) {
        log('Error processing dynamic link: $error',
            name: 'Dynamic Link Handler', stackTrace: stackTrace);
      }
    }
  }

  /// Hands [link] to the first registered handler that claims it, and reports
  /// whether one did. The navigation context is resolved only after a handler
  /// claims the link and a null context aborts the dispatch.
  Future<bool> _dispatch(DeepLink link) async {
    for (final handler in _handlers) {
      if (!handler.canHandle(link)) continue;
      final context = SafeNavigator.context;
      if (context == null) return true;
      // held at the details gate: the link opens once the person is let in
      if (FirstInfoGate.defer(() {
        final later = SafeNavigator.context;
        if (later != null) handler.handle(later, link);
      })) {
        return true;
      }
      await handler.handle(context, link);
      return true;
    }
    return false;
  }

  /// base64url of the JSON of [value]: the form a share link carries its payload in.
  static String encodePayload(Object? value) =>
      base64UrlEncode(utf8.encode(jsonEncode(value)));

  /// The share link that opens the app (or the store) with [payload] as the
  /// `data` the link page hands over. A feature builds its own prefix.
  Future<String> buildShareLink(String payload) async =>
      '${EndPoints.domainURL}/deeplink?data=$payload';
}

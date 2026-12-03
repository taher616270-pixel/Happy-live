import 'package:flutter/widgets.dart';

/// One incoming deep link, already unwrapped by `core`'s `DynamicLinkHandler`.
///
/// The handler owns the transport concerns only — listening on the OS link
/// stream, pulling the `?data=` value out of the URI, and (for links that carry
/// no `<feature>_` prefix) base64url+JSON-decoding the envelope. Everything
/// past that — which screen a link opens and what it pushes — belongs to the
/// feature that owns the screen, which is why it arrives here as data.
class DeepLink {
  const DeepLink({
    required this.uri,
    required this.payload,
    this.envelope,
    this.isRepeatOfLastProcessedUri = false,
  });

  /// The full incoming URI.
  final Uri uri;

  /// The raw `?data=` value, exactly as it arrived (still encoded).
  final String payload;

  /// [payload] decoded as a base64url + JSON map. Non-null only for links that
  /// carry no `<feature>_` prefix — the prefixed ones decode their own tail.
  final Map<String, dynamic>? envelope;

  /// True when this URI is the one `DynamicLinkHandler` processed last.
  final bool isRepeatOfLastProcessedUri;

  bool hasPrefix(String prefix) => payload.startsWith(prefix);

  String stripPrefix(String prefix) => payload.substring(prefix.length);
}

/// Implemented by a feature that owns one kind of deep link, and published
/// through `FeatureModule.deepLinkHandlers`.
///
/// `core` walks the registered handlers in `appModules` order and gives the
/// link to the first one that claims it, so a buyer who deletes a feature also
/// deletes its link branch — `core` never names a feature's screens.
abstract class DeepLinkHandler {
  /// Cheap, side-effect-free test. Must not throw: every registered handler is
  /// asked before the link is dispatched.
  bool canHandle(DeepLink link);

  Future<void> handle(BuildContext context, DeepLink link);
}

/// Opt-in add-on for a [FeatureModule] that owns deep links.
///
/// It is deliberately a SEPARATE interface rather than a member of
/// `FeatureModule`: every module `implements` that contract, and Dart requires
/// an implementer to supply every member — so putting the getter there would
/// force every module to declare it, including the ones that own no link.
/// A module that owns a link writes `implements FeatureModule, DeepLinkProvider`
/// and the rest stay untouched.
abstract class DeepLinkProvider {
  List<DeepLinkHandler> get deepLinkHandlers;
}

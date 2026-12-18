import 'package:general/src/core/base/stream_engine_errors.dart';

/// Errors a module knows are harmless noise or recoverable, so the app's error handler does not report them as
/// crashes. The stream engine's own errors (stream_engine_errors.dart) are known here from the start, once, whichever feature
/// runs on the engine; a module that owns any other plugin registers what that plugin's errors look like.
abstract final class KnownErrors {
  static final Set<String> _quietStack = {};
  static final List<List<String>> _quietMessages = [...streamEngineQuietMessages];
  static final Set<String> _nonFatal = {...streamEngineNonFatal};
  static final Set<String> _nonFatalStack = {...streamEngineNonFatalStack};
  static final List<List<String>> _nonFatalAllOf = [...streamEngineNonFatalAllOf];

  /// Errors to swallow: [stack] are signatures found in the stack trace, each [messageAllOf] group is
  /// a set of fragments that must all be in the error text.
  static void registerQuiet({
    Iterable<String> stack = const [],
    Iterable<List<String>> messageAllOf = const [],
  }) {
    _quietStack.addAll(stack);
    for (final group in messageAllOf) {
      if (!_quietMessages.any((g) => g.join('\u0000') == group.join('\u0000'))) _quietMessages.add(group);
    }
  }

  /// Errors that were survived and are recorded, but not as a fatal crash: [messages] are fragments of the error text, [stack]
  /// are signatures found in the stack trace (or in the text), each [messageAllOf] group is a set of fragments that must all be in the text.
  static void registerNonFatal(
    Iterable<String> messages, {
    Iterable<String> stack = const [],
    Iterable<List<String>> messageAllOf = const [],
  }) {
    _nonFatal.addAll(messages);
    _nonFatalStack.addAll(stack);
    for (final group in messageAllOf) {
      if (!_nonFatalAllOf.any((g) => g.join('\u0000') == group.join('\u0000'))) _nonFatalAllOf.add(group);
    }
  }

  static bool isQuietStack(StackTrace? stack) {
    if (stack == null) return false;
    final text = stack.toString();
    return _quietStack.any(text.contains);
  }

  static bool isQuietMessage(String text) => _quietMessages.any((group) => group.every(text.contains));

  static bool isNonFatal(String text, {StackTrace? stack}) =>
      _nonFatal.any(text.contains) ||
      _nonFatalAllOf.any((group) => group.every(text.contains)) ||
      _nonFatalStack.any(text.contains) ||
      (stack != null && _nonFatalStack.any(stack.toString().contains));
}

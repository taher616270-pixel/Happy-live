import 'package:flutter/foundation.dart';
import 'package:general/src/core/index.dart';

class MediaUploadProgress {
  MediaUploadProgress._();

  static final Map<String, ValueNotifier<double>> _progress = {};
  static final Map<String, CancelToken> _tokens = {};

  static ValueListenable<double> of(String clientKey) =>
      _progress.putIfAbsent(clientKey, () => ValueNotifier<double>(0));

  static CancelToken begin(String clientKey) {
    final token = CancelToken();
    _tokens[clientKey] = token;
    _progress.putIfAbsent(clientKey, () => ValueNotifier<double>(0)).value = 0;
    return token;
  }

  static void report(String clientKey, int sent, int total) {
    if (total <= 0) return;
    final notifier = _progress[clientKey];
    if (notifier == null) return;
    notifier.value = (sent / total).clamp(0.0, 1.0);
  }

  static bool cancel(String clientKey) {
    final token = _tokens[clientKey];
    if (token == null || token.isCancelled) return false;
    token.cancel('cancelled by the user');
    return true;
  }

  static bool isCancelled(String clientKey) => _tokens[clientKey]?.isCancelled ?? false;

  static void end(String clientKey) {
    _tokens.remove(clientKey);
    _progress.remove(clientKey);
  }

  @visibleForTesting
  static void reset() {
    _progress.clear();
    _tokens.clear();
  }
}

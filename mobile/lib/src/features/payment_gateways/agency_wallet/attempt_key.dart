import 'package:dio/dio.dart';
import 'package:general/src/components/idempotency_key/idempotency_key.dart';

/// The idempotency key of one money action of a screen: the same key for every press of the same payload until the server answered
/// (a success, or a final refusal), then a new one. A lost answer after a success then makes the next press the same request for the server, not a second one.
class AttemptKey {
  String? _payload;
  String _key = IdempotencyKey.generate();

  /// The key to send for [payload] (a string that says everything the request carries): a changed payload is a new request, so a new key.
  String of(String payload) {
    if (_payload != payload) {
      _payload = payload;
      _key = IdempotencyKey.generate();
    }
    return _key;
  }

  /// The request ended without an answer to retry on: a success ([error] null) or a final 4xx. A network error or a 5xx keeps the key.
  void settled([Object? error]) {
    if (error == null || isFinalRefusal(error)) {
      _payload = null;
      _key = IdempotencyKey.generate();
    }
  }

  static bool isFinalRefusal(Object error) {
    if (error is! DioException) return false;
    final code = error.response?.statusCode;
    return code != null && code >= 400 && code < 500 && code != 408 && code != 425 && code != 429;
  }
}

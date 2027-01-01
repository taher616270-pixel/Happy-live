import 'package:uuid/uuid.dart';

/// One idempotency key per purchase ATTEMPT, never per retry: [generate] is called once when a buy or send is started
/// (one tap, one key) and the same value goes out as the [header] of that single request, so an automatic retry of the
/// request reuses it and a new tap gets a new key.
class VipIdempotencyKey {
  VipIdempotencyKey._();

  static const String header = 'Idempotency-Key';

  static String generate() => const Uuid().v4();
}

import 'package:uuid/uuid.dart';

/// One idempotency key per purchase ATTEMPT, never per retry.
///
/// Call [generate] ONCE at the top of a purchase/charge repository or
/// data-source method (one button press == one call == one key), then send
/// the same value as the [header] on that single HTTP request. An automatic
/// retry of that exact request (dio_smart_retry resends the same
/// `RequestOptions`, headers included) reuses it for free — the key never
/// changes mid-retry. A brand new purchase attempt is a fresh call to the
/// method, which naturally gets a fresh key.
///
/// The server does not reject requests missing this header yet —
/// `IDEMPOTENCY_ENFORCE_KEY` is off by default while older installed builds
/// catch up (see the app idempotency-key spec). Send it anyway on
/// every purchase path from now on, so protection is already in place before
/// enforcement is turned on server-side.
class IdempotencyKey {
  IdempotencyKey._();

  static const String header = 'Idempotency-Key';

  static String generate() => const Uuid().v4();
}

import 'package:general/src/core/base/ban_notice.dart';

/// How to reach customer service (Settings > Brand > Contact information), as the app-check answer's `support` object. The login screen
/// shows it to someone who cannot sign in; the ban screen has its own copy inside the ban answer. Absent in an answer (an older server)
/// keeps what the phone already has; an object with nothing usable clears it.
abstract final class SupportContact {
  const SupportContact._();

  static BanSupport? current;

  static void applyFromJson(dynamic raw) {
    if (raw is! Map) return;
    current = BanSupport.fromJson(raw);
  }
}

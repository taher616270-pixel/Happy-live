import 'package:general/src/components/idempotency_key/idempotency_key.dart';
import 'package:general/src/core/index.dart';

class ChargeToParam extends Equatable {
  final String userId, amount;
  final String? userType;

  /// One key per press of a charge button, minted at construction (same design as
  /// [SendMallParam]): an automatic retry of the very same request reuses it, and the
  /// next press is a new object, so a new key. Sent as the Idempotency-Key header by
  /// the three charge calls (charge_to, charge_dollar_for_owner, charge-agency).
  final String idempotencyKey;

  ChargeToParam({
    required this.userId,
    required this.amount,
    this.userType,
    String? idempotencyKey,
  }) : idempotencyKey = idempotencyKey ?? IdempotencyKey.generate();

  @override
  List<Object?> get props => [
        userId,
        amount,
        userType,
      ];
}

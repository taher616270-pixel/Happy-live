import 'package:equatable/equatable.dart';

/// A single row of the comprehensive dollar ledger
/// (`GET /api/agencies/wallet-log`). It surfaces EVERY wallet movement —
/// incoming and outgoing — straight from `wallet_logs`, replacing the partial
/// host-earnings-log that only reconstructed target achievements + transfers.
///
/// [direction] is `'in'` for money credited (green) and `'out'` for money
/// debited or held (red); [amount] is always the positive magnitude, the sign
/// is carried by the direction. [title] and [counterpart] arrive already
/// localized in Arabic from the server.
class WalletLogEntity extends Equatable {
  final int? id;
  final String? direction;
  final String? title;
  final String? counterpart;
  final double? amount;
  final String? createdAt;

  const WalletLogEntity({
    this.id,
    this.direction,
    this.title,
    this.counterpart,
    this.amount,
    this.createdAt,
  });

  bool get isCredit => direction == 'in';

  @override
  List<Object?> get props => [
        id,
        direction,
        title,
        counterpart,
        amount,
        createdAt,
      ];
}

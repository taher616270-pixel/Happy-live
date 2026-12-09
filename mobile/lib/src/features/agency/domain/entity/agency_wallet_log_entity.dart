import 'package:equatable/equatable.dart';

/// A single row of the agency's OWN wallet ledger
/// (`GET /api/agencies/agency-wallet-log`) — entirely separate from
/// [WalletLogEntity] (`agencies/wallet-log`), which stays the host's
/// PERSONAL wallet. Owner decision (2026-08-31): the two wallets, and their
/// two logs, never mix.
///
/// [direction] is `'in'` for money credited (green) and `'out'` for money
/// debited (red); [amount] is always the positive magnitude, the sign is
/// carried by the direction. [host] is who triggered the movement (e.g. the
/// host who achieved a target the agency owner takes a cut of) — null when a
/// row has no single associated host (e.g. a shipping-agency movement), in
/// which case only [title] should be shown, no broken "host: -" line.
/// [title] and [counterpart] arrive already localized in Arabic from the
/// server, same as [WalletLogEntity].
class AgencyWalletLogEntity extends Equatable {
  final int? id;
  final String? direction;
  final String? title;
  final String? host;
  final String? counterpart;
  final double? amount;
  final String? createdAt;

  const AgencyWalletLogEntity({
    this.id,
    this.direction,
    this.title,
    this.host,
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
        host,
        counterpart,
        amount,
        createdAt,
      ];
}

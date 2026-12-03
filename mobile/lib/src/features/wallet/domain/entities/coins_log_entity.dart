import 'package:equatable/equatable.dart';

/// A single row of the coin ledger (`GET /api/coins-log`): every coin movement, recharges, gifts, daily rewards,
/// purchases. [amount] is signed (negative = debit, positive = credit); [isCredit] mirrors that for coloring.
class CoinsLogEntity extends Equatable {
  final int? id;
  final String? type;
  final String? title;
  final String? subType;
  final String? itemName;
  final int? amount;
  final double? amountBefore;
  final bool? isCredit;
  final String? createdAt;

  const CoinsLogEntity({
    this.id,
    this.type,
    this.title,
    this.subType,
    this.itemName,
    this.amount,
    this.amountBefore,
    this.isCredit,
    this.createdAt,
  });

  @override
  List<Object?> get props => [
    id,
    type,
    title,
    subType,
    itemName,
    amount,
    amountBefore,
    isCredit,
    createdAt,
  ];
}

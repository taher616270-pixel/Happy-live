import 'package:flutter/foundation.dart';
import 'package:general/src/core/utils/app_num.dart';

int _int(Object? value, [int fallback = 0]) => AppNum.toInt64(value, fallback: fallback);

/// The user's diamonds and the price: [rate] is how many diamonds are one coin (null: the panel set none, the exchange is closed).
@immutable
class UserDiamondSummary {
  const UserDiamondSummary({required this.balance, required this.rate});

  factory UserDiamondSummary.fromJson(Map<String, dynamic> json) {
    final rate = json['diamonds_per_coin'];
    return UserDiamondSummary(balance: _int(json['balance']), rate: rate == null ? null : _int(rate));
  }

  final int balance;
  final int? rate;

  UserDiamondSummary withBalance(int value) => UserDiamondSummary(balance: value, rate: rate);

  @override
  bool operator ==(Object other) => other is UserDiamondSummary && other.balance == balance && other.rate == rate;

  @override
  int get hashCode => Object.hash(balance, rate);
}

/// One line of the diamond ledger (the screen lists the exchanges: the diamonds taken and the coins given).
@immutable
class UserDiamondLine {
  const UserDiamondLine({required this.id, required this.type, required this.amount, required this.coins, required this.createdAt});

  factory UserDiamondLine.fromJson(Map<String, dynamic> json) => UserDiamondLine(
        id: _int(json['id']),
        type: '${json['type'] ?? ''}',
        amount: _int(json['amount']),
        coins: _int(json['coins']),
        createdAt: DateTime.tryParse('${json['created_at'] ?? ''}')?.toLocal(),
      );

  final int id;
  final String type;
  final int amount;
  final int coins;
  final DateTime? createdAt;

  bool get isExchange => type == 'exchanges_diamonds';
}

/// What a finished conversion answers.
@immutable
class UserDiamondConversion {
  const UserDiamondConversion({required this.coins, required this.taken, required this.diamondBalance, required this.coinBalance});

  factory UserDiamondConversion.fromJson(Map<String, dynamic> json) => UserDiamondConversion(
        coins: _int(json['coins']),
        taken: _int(json['diamonds_taken']),
        diamondBalance: _int(json['diamond_balance']),
        coinBalance: _int(json['coin_balance']),
      );

  final int coins;
  final int taken;
  final int diamondBalance;
  final int coinBalance;
}

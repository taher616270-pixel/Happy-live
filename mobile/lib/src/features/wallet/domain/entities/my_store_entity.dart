import 'package:general/src/core/index.dart';

class MyStoreEntity extends Equatable {
  final dynamic coupons;
  final dynamic coins;
  final dynamic coinsNew;
  final dynamic diamonds;
  final dynamic agentUsd;
  final dynamic userUsd;
  final dynamic walletBalance;
  final dynamic id;

  const MyStoreEntity({
     this.coupons,
     this.coins,
     this.coinsNew,
     this.diamonds,
     this.agentUsd,
     this.userUsd,
     this.walletBalance,
     this.id,
  });

  MyStoreEntity copyWith({
    dynamic coupons,
    dynamic coins,
    dynamic coinsNew,
    dynamic diamonds,
    dynamic agentUsd,
    dynamic userUsd,
    dynamic walletBalance,
    dynamic id,
  }) {
    return MyStoreEntity(
      coupons: coupons ?? this.coupons,
      coins: coins ?? this.coins,
      coinsNew: coinsNew ?? this.coinsNew,
      diamonds: diamonds ?? this.diamonds,
      agentUsd: agentUsd ?? this.agentUsd,
      userUsd: userUsd ?? this.userUsd,
      walletBalance: walletBalance ?? this.walletBalance,
      id: id ?? this.id,
    );
  }

  @override
  List<Object?> get props => [
    coupons,
    coins,
    coinsNew,
    diamonds,
    agentUsd,
    userUsd,
    walletBalance,
    id,
  ];
}

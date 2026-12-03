import 'package:general/src/core/index.dart';
import 'package:general/src/features/wallet/domain/entities/my_store_entity.dart';

class MyStoreModel extends MyStoreEntity {
  const MyStoreModel({
    super.id,
    super.coupons,
    super.coins,
    super.coinsNew,
    super.diamonds,
    super.agentUsd,
    super.userUsd,
    super.walletBalance,
  });

  factory MyStoreModel.fromJson(Map<String, dynamic> data) {
    return MyStoreModel(
      id: parseValue<int>(data['id'], 0),
      coupons: parseValue<String>(data['coupons'], '0'),
      coins: parseValue<int>(data['coins'], 0),
      coinsNew: parseValue<String>(data['coins_new'], '0'),
      diamonds: parseValue<int>(data['diamonds'], 0),
      agentUsd: parseValue<double>(data['host_usd'], 0.0),
      userUsd: parseValue<double>(data['user_usd'], 0.0),
      walletBalance: parseValue<double>(data['wallet_user_balance'], 0.0),
    );
  }

  @override
  List<Object?> get props => [
        id,
        coupons,
        coins,
        coinsNew,
        diamonds,
        agentUsd,
        userUsd,
        walletBalance,
      ];
}

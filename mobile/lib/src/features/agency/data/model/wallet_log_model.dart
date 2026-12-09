import 'package:general/src/core/index.dart';
import 'package:general/src/features/agency/domain/entity/wallet_log_entity.dart';

class WalletLogModel extends WalletLogEntity {
  const WalletLogModel({
    super.id,
    super.direction,
    super.title,
    super.counterpart,
    super.amount,
    super.createdAt,
  });

  factory WalletLogModel.fromJson(dynamic json) {
    if (json is! Map) return const WalletLogModel();
    return WalletLogModel(
      id: parseValue<int>(json['id'], 0),
      direction: parseValue<String>(json['direction'], 'in'),
      title: parseValue<String>(json['title'], ''),
      counterpart: parseValue<String>(json['counterpart'], '-'),
      amount: parseValue<double>(json['amount'], 0),
      createdAt: parseValue<String>(json['created_at'], ''),
    );
  }
}

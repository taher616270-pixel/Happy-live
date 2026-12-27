import 'package:general/src/core/index.dart';
import 'package:general/src/features/agency/domain/entity/agency_wallet_log_entity.dart';

class AgencyWalletLogModel extends AgencyWalletLogEntity {
  const AgencyWalletLogModel({
    super.id,
    super.direction,
    super.title,
    super.host,
    super.counterpart,
    super.amount,
    super.createdAt,
  });

  factory AgencyWalletLogModel.fromJson(dynamic json) {
    if (json is! Map) return const AgencyWalletLogModel();
    return AgencyWalletLogModel(
      id: parseValue<int>(json['id'], 0),
      direction: parseValue<String>(json['direction'], 'in'),
      title: parseValue<String>(json['title'], ''),
      host:
          json['host'] == null ? null : parseValue<String>(json['host'], ''),
      counterpart: parseValue<String>(json['counterpart'], '-'),
      amount: parseValue<double>(json['amount'], 0),
      createdAt: parseValue<String>(json['created_at'], ''),
    );
  }
}

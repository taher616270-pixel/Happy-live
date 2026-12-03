import 'package:general/src/core/index.dart';
import 'package:general/src/features/wallet/domain/entities/coins_log_entity.dart';

class CoinsLogModel extends CoinsLogEntity {
  const CoinsLogModel({
    super.id,
    super.type,
    super.title,
    super.subType,
    super.itemName,
    super.amount,
    super.amountBefore,
    super.isCredit,
    super.createdAt,
  });

  factory CoinsLogModel.fromJson(dynamic json) {
    if (json is! Map) return const CoinsLogModel();
    return CoinsLogModel(
      id: parseValue<int>(json['id'], 0),
      type: parseValue<String>(json['type'], ''),
      title: parseValue<String>(json['title'], ''),
      subType:
          json['sub_type'] == null
              ? null
              : parseValue<String>(json['sub_type'], ''),
      itemName:
          json['item_name'] == null
              ? null
              : parseValue<String>(json['item_name'], ''),
      amount: parseValue<int>(json['amount'], 0),
      amountBefore: parseValue<double>(json['amount_before'], 0),
      isCredit: parseValue<bool>(json['is_credit'], false),
      createdAt: parseValue<String>(json['created_at'], ''),
    );
  }
}

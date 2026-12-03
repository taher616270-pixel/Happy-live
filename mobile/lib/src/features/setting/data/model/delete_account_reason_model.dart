import '../../../../core/utils/methods.dart';
import '../../domain/entities/delete_account_reason_entity.dart';

class DeleteAccountReasonModel extends DeleteAccountReasonEntity {
  const DeleteAccountReasonModel({required super.id, required super.title});

  factory DeleteAccountReasonModel.fromJson(Map<String, dynamic> json) {
    return DeleteAccountReasonModel(
      id: parseValue<int>(json['id'], 0),
      title: parseValue<String>(json['title'], ""),
    );
  }
}

import 'package:general/src/core/index.dart';
import 'package:general/src/features/account_switch/domain/entities/linked_account_entity.dart';

class LinkedAccountModel extends LinkedAccountEntity {
  const LinkedAccountModel({
    required super.id,
    required super.image,
    required super.name,
    required super.uid,
    required super.key,
    required super.canSwitch,
  });

  factory LinkedAccountModel.fromJson(Map<String, dynamic> json) {
    return LinkedAccountModel(
      id: parseValue<int>(json['id'], 0),
      image: parseValue<String>(json['image'], ''),
      name: parseValue<String>(json['name'], ''),
      uid: parseValue<String>(json['uid'], ''),
      key: parseValue<String>(json['key'], ''),
      canSwitch: parseValue<bool>(json['can_switch'], true),
    );
  }
}

class CurrentAccountModel extends CurrentAccountEntity {
  const CurrentAccountModel({
    required super.image,
    required super.name,
    required super.key,
  });

  factory CurrentAccountModel.fromJson(Map<String, dynamic> json) {
    return CurrentAccountModel(
      image: parseValue<String>(json['image'], ''),
      name: parseValue<String>(json['name'], ''),
      key: parseValue<String>(json['key'], ''),
    );
  }
}

class MyAccountsModel extends MyAccountsEntity {
  const MyAccountsModel({required super.current, required super.other});

  factory MyAccountsModel.fromJson(Map<String, dynamic> json) {
    return MyAccountsModel(
      current: CurrentAccountModel.fromJson(
        Map<String, dynamic>.from(json['current'] ?? {}),
      ),
      other: (json['other'] as List? ?? [])
          .map((e) => LinkedAccountModel.fromJson(Map<String, dynamic>.from(e)))
          .toList(),
    );
  }
}

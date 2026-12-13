import 'package:general/src/features/agency/agency.dart';

import 'package:general/src/core/index.dart';

class AgencyHistoryModel extends AgencyHistoryEntity {
  const AgencyHistoryModel({
    required super.id,
    required super.uid,
    required super.image,
    required super.name,
    required super.totalUsed,
    required super.diamonds,
  });

  // Factory method to create the model from JSON
  factory AgencyHistoryModel.fromJson(Map<String, dynamic> json) {
    return AgencyHistoryModel(
      id: parseValue<int>(json['id'], 0),
      uid: parseValue<String>(json['uid'], ''),
      image: parseValue<String>(json['image'], ''),
      name: parseValue<String>(json['name'], ''),
      totalUsed: parseValue<int>(json['total_used'], 0),
      diamonds: parseValue<int>(json['diamonds'], 0),
    );
  }

  // Method to convert the model to JSON format
  Map<String, dynamic> toJson() {
    return {
      'id': id,
      'uid': uid,
      'image': image,
      'name': name,
      'total_used': totalUsed,
      'diamonds': diamonds,
    };
  }
}

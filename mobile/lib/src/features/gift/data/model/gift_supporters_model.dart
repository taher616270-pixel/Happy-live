import 'package:general/src/core/index.dart';
import 'package:general/src/features/gift/data/model/gift_supporter.dart';

class GiftSupportersModel extends Equatable {
  final List<GiftSupporter> topUser;
  final List<GiftSupporter> otherUsers;
  const GiftSupportersModel({
    required this.topUser,
    required this.otherUsers
  });

  factory GiftSupportersModel.fromJson(Map<String, dynamic> json) {
    return GiftSupportersModel(

      topUser: List<GiftSupporter>.from(
        (json['top'] is List ? json['top'] as List : const [])
            .whereType<Map<String, dynamic>>()
            .map((element) => GiftSupporter.fromJson(element)),
      ),
      otherUsers: List<GiftSupporter>.from(
        (json['other'] is List ? json['other'] as List : const [])
            .whereType<Map<String, dynamic>>()
            .map((element) =>  GiftSupporter.fromJson(element)),
      ),
    );
  }

  @override
  List<Object?> get props => [
    otherUsers,
    topUser
  ];
}

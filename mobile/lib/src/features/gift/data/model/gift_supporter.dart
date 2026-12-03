import 'package:equatable/equatable.dart';
import 'package:general/src/core/base/user_fields.dart';

import 'package:general/src/core/utils/methods.dart';

class GiftSupporter extends Equatable {
  final int? id;
  final String? name;
  final String? image;
  final int? gender;
  final int? senderLevel;
  final int? receiverLevel;
  final String? total;
  final UserExtras extras;
  final int? vipLevel;
  final String? uid;
  final double? totalDiff;
  const GiftSupporter(
      {this.id,
      this.name,
      this.image,
      this.gender,
      this.senderLevel,
      this.receiverLevel,
      this.total,
      this.extras = UserExtras.none,
      this.totalDiff,
      this.uid,
      this.vipLevel,
      });
  factory GiftSupporter.fromJson(Map<String, dynamic> json) {
    return GiftSupporter(
      id: parseValue<int>(json['id'], 0),
      name: parseValue<String>(json['name'], ''),
      extras: UserExtras.none.merge(json, const <String>{}),
      image: parseValue<String>(json['image'], ''),
      gender: parseValue<int>(json['gender'], 0),
      senderLevel: parseValue<int>(json['sender_level'], 0),
      receiverLevel: parseValue<int>(json['receiver_level'], 0),
      vipLevel: parseValue<int>(json['vip'], 0),
      total: parseValue<String>(json['total'], ''),
      uid: parseValue<String>(json['uid'], ''),
      totalDiff: parseValue<double>(json['total_diff'], 0.0),
    );
  }

  @override
  List<Object?> get props => [
        id,
        name,
        image,
        gender,
        senderLevel,
        receiverLevel,
        total,
        extras,
        totalDiff,
      ];
}

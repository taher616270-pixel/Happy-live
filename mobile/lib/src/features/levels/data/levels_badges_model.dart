
import 'package:general/src/core/utils/methods.dart';
import 'package:general/src/features/levels/domain/level_badges_entity.dart';

class LevelsBadgesModel extends LevelBadgesEntity {
  const LevelsBadgesModel({
    super.minlevel,
    super.maxlevel,
    super.badge,
  })  ;

  factory LevelsBadgesModel.fromJson(Map<String, dynamic> json) {
    return LevelsBadgesModel(
      minlevel: parseValue<int>(json['minlevel'], 0),
      maxlevel: parseValue<int>(json['maxlevel'], 0),
      badge: parseValue<String>(json['badge'], ''),
    );
  }

}


class BadgesModel extends BadgesEntity {
  const BadgesModel({
    super.reciver,
    super.sender,
    super.charge,
  })  ;

  factory BadgesModel.fromJson(Map<String, dynamic> json) {
    return BadgesModel(
      sender: json['sender'] is List
          ? (json['sender'] as List)
          .whereType<Map<String, dynamic>>()
          .map((e) => LevelsBadgesModel.fromJson(e))
          .toList() :[],
      reciver: json['receiver'] is List
          ? (json['receiver'] as List)
          .whereType<Map<String, dynamic>>()
          .map((e) => LevelsBadgesModel.fromJson(e))
          .toList() :[],
      charge: json['charge'] is List
          ? (json['charge'] as List)
          .whereType<Map<String, dynamic>>()
          .map((e) => LevelsBadgesModel.fromJson(e))
          .toList() :[],
    );
  }


}

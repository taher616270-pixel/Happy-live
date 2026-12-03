import 'package:general/src/features/room/room_strings.dart';
import 'package:general/src/features/room/domain/entities/room_parts_entity.dart';
import 'package:general/src/core/index.dart';

class CountryRoomModel extends CountryRoomEntity {
  const CountryRoomModel({
    required super.id,
    required super.name,
    required super.flag,
    required super.phoneCode,
    required super.lang,
    super.iso,
  });

  factory CountryRoomModel.fromJson(Map<String, dynamic> data) {
    return CountryRoomModel(
      id: parseValue<int>(data['id'], 0),
      name: parseValue<String>(data['name'], ''),
      flag: parseValue<String>(data['flag'], ''),
      phoneCode: parseValue<String>(data['phone_code'], ''),
      lang: parseValue<String>(data['lang'], ''),
      iso: parseValue<String>(data['iso'], ''),
    );
  }
}

class GameModel extends GameEntity {
  const GameModel({
    super.id,
    super.name,
    super.image,
    super.url,
    super.highSafety,
  });

  factory GameModel.fromJson(Map<String, dynamic> json) {
    return GameModel(
      id: parseValue<int>(json['id'], 0),
      name: parseValue<String>(json['name'], ''),
      image: parseValue<String>(json['image'], ''),
      url: parseValue<String>(json['url'], ''),
      highSafety: parseValue<int>(json['high_safety'], 0),
    );
  }
}

class AgencyModel extends AgencyEntity {
  const AgencyModel({
    required super.id,
    required super.name,
  });

  factory AgencyModel.fromJson(Map<String, dynamic> json) {
    return AgencyModel(
      id: parseValue<int>(json['id'], 0),
      name: parseValue<String>(json['name'], RoomStrings.noAgen.tr()),
    );
  }
}

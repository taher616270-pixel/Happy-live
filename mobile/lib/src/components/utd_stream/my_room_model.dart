import 'package:general/src/core/index.dart';
import 'package:general/src/components/utd_stream/my_room_entity.dart';

class MyRoomModel extends MyRoomEntity {
  const MyRoomModel({
    required super.id,
    required super.name,
    required super.cover,
    required super.background,
    required super.giftPrice,
    required super.mode,
    required super.ownerUid,
    required super.isPk,
    required super.showPk,
    required super.passwordStatus,
    required super.typeName,
    required super.typeImg,
  });

  factory MyRoomModel.fromJson(Map<String, dynamic> json) {
    final typeField = json["type"];

    String typeName = '';
    String typeImg = '';

    if (typeField is Map<String, dynamic>) {
      typeName = parseValue<String>(typeField["name"], '');
      typeImg = parseValue<String>(typeField["img"], '');
    } else if (typeField is String) {
      typeName = typeField; // e.g. "app"
      typeImg = ''; // no image if string
    }

    return MyRoomModel(
      id: parseValue<int>(json['id'], 0),
      name: parseValue<String>(json['room_name'], ''),
      cover: parseValue<String>(json['room_cover'], ''),
      background: parseValue<String>(json['room_background'], ''),
      giftPrice: parseValue<String>(json['giftPrice'], '0'),
      mode: parseValue<int>(json['mode'], 0),
      ownerUid: parseValue<String>(json['owner_uid'], ''),
      isPk: parseValue<int>(json['is_pk'], 0),
      showPk: parseValue<int>(json['show_pk'], 0),
      passwordStatus: parseValue<bool>(json['password_status'], false),
      typeName: typeName,
      typeImg: typeImg,
    );
  }
}

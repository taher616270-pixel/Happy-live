import 'package:general/src/features/room/data/model/room_top_user_model.dart';
import 'package:general/src/features/room/domain/entities/room_top_board.dart';

class RoomTopBoardModel extends RoomTopBoard {
  const RoomTopBoardModel({
    required RoomTopUserModel super.userEntity,
    required super.usersEntity,
    required super.otherUsersEntity,
  });

  factory RoomTopBoardModel.fromJson(Map<String, dynamic> json) {
    return RoomTopBoardModel(
      userEntity: json['user'] is Map<String, dynamic>
          ? RoomTopUserModel.fromJson(json['user'], isSelfCard: true)
          : const RoomTopUserModel(),
      usersEntity: List<RoomTopUserModel>.from(
        (json['top'] is List ? json['top'] as List : const [])
            .whereType<Map<String, dynamic>>()
            .map((element) => RoomTopUserModel.fromJson(element)),
      ),
      otherUsersEntity: List<RoomTopUserModel>.from(
        (json['other'] is List ? json['other'] as List : const [])
            .whereType<Map<String, dynamic>>()
            .map((element) => RoomTopUserModel.fromJson(element)),
      ),
    );
  }
}

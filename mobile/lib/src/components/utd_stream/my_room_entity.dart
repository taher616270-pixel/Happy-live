import 'package:equatable/equatable.dart';

class MyRoomEntity extends Equatable {
  final int id;
  final String name;
  final String cover;
  final String background;
  final String giftPrice;
  final int mode;
  final dynamic ownerUid;
  final int isPk;
  final int showPk;
  final bool passwordStatus;
  final String typeName;
  final String typeImg;

  const MyRoomEntity({
    required this.id,
    required this.name,
    required this.cover,
    required this.background,
    required this.giftPrice,
    required this.mode,
    required this.ownerUid,
    required this.isPk,
    required this.showPk,
    required this.passwordStatus,
    required this.typeName,
    required this.typeImg,
  });

  @override
  List<Object?> get props => [
        id,
        name,
        cover,
        background,
        giftPrice,
        mode,
        ownerUid,
        isPk,
        showPk,
        passwordStatus,
        typeName,
        typeImg,
      ];
}

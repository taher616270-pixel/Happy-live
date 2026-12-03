import 'package:equatable/equatable.dart';

class MomentLikesEntity extends Equatable {
  final int? userId;
  final String? uid;
  final String userImage;
  final String userName;
  final String createdAt;
  final String? senderImage;
  final String? receiverImage;
  /*



  String? userImage;
  */

  const MomentLikesEntity({
    required this.userId,
    required this.uid,
    required this.userImage,
    required this.userName,
    required this.createdAt,
    required this.senderImage,
    required this.receiverImage,
  });

  @override
  List<Object?> get props => [
        userId,
        uid,
        userImage,
        userName,
        createdAt,
        senderImage,
        receiverImage,
      ];
}

import 'package:equatable/equatable.dart';

class LevelEntity extends Equatable {
  final int? senderNum;
  final int? senderLevel;
  final int? nextSenderLevel;
  final double? senderPer;
  final double? senderRemining;
  final num? remSenderLevel;
  final int? reciverNum;
  final int? reciverLevel;
  final num? nextReciverLevel;
  final double? reciverPer;
  final num? remReceiverLevel;
  final String? senderImage;
  final String? receiverImage;

  const LevelEntity({
    this.senderNum,
    this.senderLevel,
    this.nextSenderLevel,
    this.senderPer,
    this.senderRemining,
    this.remSenderLevel,
    this.reciverNum,
    this.reciverLevel,
    this.nextReciverLevel,
    this.reciverPer,
    this.remReceiverLevel,
    this.senderImage,
    this.receiverImage,
  });

  @override
  List<Object?> get props =>
      [
        senderNum,
        senderLevel,
        nextSenderLevel,
        senderPer, senderRemining,
        remSenderLevel,
        reciverNum,
        reciverLevel,
        nextReciverLevel,
        reciverPer,
        remReceiverLevel,
        senderImage,
        receiverImage,
      ];
}

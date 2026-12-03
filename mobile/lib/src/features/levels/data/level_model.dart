import 'package:general/src/core/index.dart';
import 'package:general/src/features/levels/domain/level_entity.dart';

class LevelModel extends LevelEntity {
  const LevelModel({
    super.senderNum,
    super.senderLevel,
    super.nextSenderLevel,
    super.senderPer,
    super.senderRemining,
    super.remSenderLevel,
    super.reciverNum,
    super.reciverLevel,
    super.nextReciverLevel,
    super.reciverPer,
    super.remReceiverLevel,
    super.senderImage,
    super.receiverImage,
  });

  factory LevelModel.fromJson(Map<String, dynamic> map) {
    return LevelModel(
      senderNum: parseValue<int>(map['sender_num'], 0),
      senderLevel: parseValue<int>(map['sender_level'], 0),
      nextSenderLevel: parseValue<int>(map['next_sender_level'], 0),
      senderPer: parseValue<double>(map['sender_per'], 0.0),
      senderRemining: parseValue<double>(map['remaining_to_next_level'], 0.0),
      remSenderLevel: parseValue<int>(map['sender_rem'], 0),
      reciverNum: parseValue<int>(map['receiver_num'], 0),
      reciverLevel: parseValue<int>(map['receiver_level'], 0),
      nextReciverLevel: parseValue<int>(map['next_receiver_level'], 0),
      reciverPer: parseValue<double>(map['receiver_per'], 0.0),
      remReceiverLevel: parseValue<int>(map['receiver_rem'], 0),
      senderImage: parseValue<String>(map['sender_img'], ''),
      receiverImage: parseValue<String>(map['receiver_img'], ''),
    );
  }
}

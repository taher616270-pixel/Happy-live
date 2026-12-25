import 'package:general/src/core/index.dart';

class ResetCharismaParam extends Equatable {
  final String roomId;
  final String ownerId;

  const ResetCharismaParam({
    required this.roomId,
    required this.ownerId,
  });

  @override
  List<Object?> get props => [roomId, ownerId];
}

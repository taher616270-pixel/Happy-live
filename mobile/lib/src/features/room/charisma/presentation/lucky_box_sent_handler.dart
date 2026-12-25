import 'package:general/src/features/room/api.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/charisma/presentation/bloc/charisma_bloc.dart';

/// The lucky box tells the room "a box was sent" and the charisma board
/// refreshes, so the lucky box never names the charisma bloc.
const RoomMessageHandler luckyBoxSentCharismaHandler = RoomMessageHandler(
  id: 'lucky_box.sent',
  feature: 'voice_rooms',
  handle: _refreshCharisma,
);

void _refreshCharisma(RoomMessage message, Object? context) {
  final roomId = message.data['room_id'];
  if (roomId == null) return;
  di<CharismaBloc>().add(GetCharismaExtraDataEvent(roomId: roomId.toString()));
}

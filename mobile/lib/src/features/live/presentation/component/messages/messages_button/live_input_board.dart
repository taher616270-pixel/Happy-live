// Flutter imports:
import 'package:flutter/foundation.dart';
import 'package:utd_live_room_kit/utd_live_room_kit.dart' as live;
import 'package:general/src/features/live/presentation/live_room_data.dart';
import 'package:general/src/features/live/engine/input_board.dart';

/// The live room's in-room message board: the shared [InLiveMessageInputBoard]
/// bound to the LIVE chat channel.
///
/// The board and its input are identical to the audio room's in look and
/// behaviour; only the channel the message is sent on differs (the audio room's
/// controller is null during a live session).
/// @nodoc
class LiveInRoomMessageInputBoard extends InLiveMessageInputBoard {
  LiveInRoomMessageInputBoard({super.mention, super.rootNavigator})
      : super(
          roomIdResolver: _liveRoomId,
          messageSender: _sendOnLiveChannel,
          chatBannedResolver: _liveChatBanned,
          participantIds: _participantIds,
        );

  /// The people in the live room now, for the @mention sheet: the same list
  /// the visitors strip shows (registry plus the media session), the current
  /// one first and again whenever someone joins or leaves.
  static Stream<List<int>> _participantIds() async* {
    final controller = LiveRoomData.instance.liveController;
    if (controller == null) {
      yield const <int>[];
      return;
    }
    List<int> ids() =>
        mentionableIds(LiveRoomData.participantsOf(controller));
    yield ids();
    await for (final _ in controller.participantsStream) {
      yield ids();
    }
  }

  /// Only people with a numeric account id can be @mentioned (the kit may also
  /// list service identities).
  @visibleForTesting
  static List<int> mentionableIds(List<live.UTDParticipant> people) => [
        for (final p in people)
          if (int.tryParse(p.id) != null) int.parse(p.id),
      ];

  @visibleForTesting
  static Stream<List<int>> participantIdsForTest() => _participantIds();

  static ValueListenable<bool>? _liveChatBanned() =>
      LiveRoomData.instance.liveController?.chatBanned;

  static String _liveRoomId() => LiveRoomData.instance.room.streamId.toString();

  static void _sendOnLiveChannel(
    String message,
    Map<String, dynamic> userData,
  ) =>
      LiveRoomData.instance.chatController?.sendMessage(
        message,
        userData: userData,
      );
}

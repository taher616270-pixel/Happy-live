import 'package:flutter/widgets.dart';
import 'package:general/src/features/live/engine/live_scene.dart';
import 'package:utd_live_room_kit/utd_live_room_kit.dart' as live;

/// A game result in the live chat is drawn by the games feature, never by the
/// live room: the games feature registers a [LiveChatLine] whose id is
/// `game.<gameType>` (`game.Dice`, `game.RPS`…). With none registered the games
/// tab is not shown and a game message is not shown anywhere (it would only be
/// a bare number).
const String kLiveGameLinePrefix = 'game.';

/// The `gameType` a chat message carries, or null for an ordinary comment.
String? liveGameTypeOf(live.UTDChatMessage message) {
  final type = message.userData['gameType']?.toString();
  return (type == null || type.isEmpty) ? null : type;
}

/// Some installed, open feature draws game lines.
bool liveHasGameLines() => hasLiveChatLineWithPrefix(kLiveGameLinePrefix);

/// The line the games feature draws for [message], or null when it draws none.
Widget? liveGameLine(
    BuildContext context, live.UTDChatMessage message, double fontSize) {
  final type = liveGameTypeOf(message);
  if (type == null) return null;
  return liveChatLineFor(
    context,
    LiveMessage(
      type: '$kLiveGameLinePrefix$type',
      data: {
        ...message.userData,
        'text': message.text,
        'messageID': message.messageID,
      },
      senderId: message.senderUserId,
    ),
    fontSize,
  );
}

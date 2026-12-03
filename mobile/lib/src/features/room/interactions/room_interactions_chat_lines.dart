import 'package:general/src/features/room/room_strings.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/api.dart';
import 'package:general/src/features/room/interactions/results/dice_result_body.dart';
import 'package:general/src/features/room/interactions/results/lucky_number_result_body.dart';
import 'package:general/src/features/room/interactions/results/rps_result_body.dart';

/// The room's interactions (part of the room): the room chat draws a result (dice, rock-paper-scissors, lucky
/// number) through a line registered per `gameType` as `game.<gameType>`. The
/// message's `text` is the result.
String _text(RoomMessage m) => m.data['text']?.toString() ?? '';

Key _key(String kind, RoomMessage m) =>
    ValueKey('${kind}_${m.data['messageID'] ?? ''}');

Widget? _padded(Widget? child) =>
    child == null
        ? null
        : Padding(
          padding: const EdgeInsets.symmetric(horizontal: AppSpace.sm),
          child: child,
        );

final List<RoomChatLine> roomInteractionsChatLines = [
  RoomChatLine(
    id: 'game.${RoomStrings.diceGame}',
    feature: 'voice_rooms',
    builder: (context, message, fontSize) {
      final n = int.tryParse(_text(message));
      return n == null
          ? null
          : DiceResultBody(key: _key('dice', message), randomNum: n);
    },
  ),
  RoomChatLine(
    id: 'game.${RoomStrings.rps}',
    feature: 'voice_rooms',
    builder: (context, message, fontSize) {
      final n = int.tryParse(_text(message));
      return n == null
          ? null
          : RockPaperScissorsResultBody(key: _key('rps', message), randomNum: n);
    },
  ),
  RoomChatLine(
    id: 'game.${RoomStrings.luckyNumGame}',
    feature: 'voice_rooms',
    builder:
        (context, message, fontSize) => _padded(
          LuckyNumberResultBody(
            key: _key('lucky', message),
            randomNum: _text(message),
          ),
        ),
  ),
];

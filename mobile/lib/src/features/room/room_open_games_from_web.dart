import 'package:general/src/components/web_view/web_view_bridge.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/room_games_button.dart';

/// A page in a web view (the game welfare event) says `open_games:room`: the page closes (the bridge does that first), and the list of games
/// opens where the user is. In a room it opens over that room, which first comes to the front (it may be minimized, or covered by the page the
/// event was opened from); in no room it opens over the screen the page was on. The room never knows the games: it asks [roomGamesPickerPlace].
const String openGamesWebPrefix = 'open_games:';

Future<void> openGamesFromWeb(String where) async {
  if (where != 'room') return;
  // The page's closing transition must be over, or the list opens under it.
  await WebViewBridge.pageClosed;
  final context = SafeNavigator.context;
  if (context == null || !context.mounted) return;

  if (Places.flag('room.stage', 'inRoom')) {
    if (Places.flag('room.stage', 'minimized')) {
      await Places.call('room.reopen', {'context': context});
    } else if (!Places.flag('room.stage', 'onStageRoute')) {
      Places.read<void Function(BuildContext)>('room.stage', 'popToRoom')?.call(context);
    }
  }
  await Places.call(roomGamesPickerPlace, {'context': context});
}

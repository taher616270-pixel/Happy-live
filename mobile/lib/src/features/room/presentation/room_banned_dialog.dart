import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/components/utd_stream/forced_exit_dialog.dart';
import 'package:general/src/features/room/room_strings.dart';

/// The room entry was refused because the user is banned. Exit runs through the room's own exit
/// ('room.exit') and nothing else.
Future<void> showRoomBannedDialog({required List<String> popUntilRoutes}) =>
    showForcedExitDialog(
      title: RoomStrings.kickedFromRoomTitle.tr(),
      popUntilRoutes: popUntilRoutes,
      titleColor: PinnedColors.textPrimary,
      confirmColor: PinnedColors.buttonText,
      exit: (context) => Places.call('room.exit', {'context': context}),
    );

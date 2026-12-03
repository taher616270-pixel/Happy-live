import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/components/utd_stream/forced_exit_dialog.dart';
import 'package:general/src/features/live/live_strings.dart';

/// The stream entry was refused because the user is banned; leaving goes through the shared exit.
Future<void> showLiveBannedDialog({required List<String> popUntilRoutes}) =>
    showForcedExitDialog(
      title: LiveStrings.kickedFromRoomTitle.tr(),
      popUntilRoutes: popUntilRoutes,
      titleColor: AppRole.textPrimary,
      confirmColor: AppRole.onAccent,
      exit: (context) => Places.call('room.exit', {'context': context}),
    );

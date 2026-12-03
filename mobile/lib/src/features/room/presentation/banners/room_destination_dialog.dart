import 'package:general/src/features/room/presentation/banners/strip_destination_dialog.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/room_strings.dart';

/// Asks whether to go to the room (or live broadcast) a banner came from.
Future<void> showRoomDestinationDialog({
  required BuildContext context,
  required String? destinationName,
  required bool isLive,
  required VoidCallback onConfirm,
}) {
  final name = (destinationName ?? '').trim();
  final title = name.isNotEmpty
      ? name
      : (isLive ? RoomStrings.liveBroadcast.tr() : RoomStrings.room.tr());
  final String question;
  if (isLive) {
    question = name.isEmpty
        ? RoomStrings.goToLiveQuestionNoName.tr()
        : RoomStrings.goToLiveQuestion.tr(namedArgs: {'name': name});
  } else {
    question = name.isEmpty
        ? RoomStrings.goToRoomQuestionNoName.tr()
        : RoomStrings.goToRoomQuestion.tr(namedArgs: {'name': name});
  }
  return showStripDestinationDialog(
    context: context,
    title: title,
    question: question,
    onConfirm: onConfirm,
  );
}

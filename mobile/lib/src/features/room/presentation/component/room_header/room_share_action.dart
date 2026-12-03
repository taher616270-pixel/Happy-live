import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/engine/room_share_dialog.dart';
import 'package:general/src/features/room/room_config.dart' show shareWithFriends;
import 'package:general/src/features/room/room.dart';

/// The share of the room the user is in: the friends sheet when the panel allows sharing with friends, else the room link. The header's button and the tools sheet's tile
/// (the mico room moves the share into the sheet) both run this.
Future<void> shareThisRoom(BuildContext context) async {
  if (shareWithFriends.value) {
    showAppBottomSheet(
      context,
      bare: true,
      child: Container(
        decoration: BoxDecoration(color: AppRole.surface, borderRadius: BorderRadius.vertical(top: Radius.circular(AppRadius.sheet.r))),
        child: Builder(builder: (_) => RoomShareDialog(roomEntity: RoomData.instance.room)),
      ),
    );
  } else {
    await shareRoomLink(context, RoomData.instance.room);
  }
}

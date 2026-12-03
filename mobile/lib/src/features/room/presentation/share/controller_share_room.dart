import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/engine/models/enter_room_model.dart';

class ShareRoomController {
  ShareRoomController();

  /// Sends the room into the user's chats through the shared [ShareTarget];
  /// without chats installed there is nobody to send to and nothing happens.
  Future<void> shareRoomMessageLink(
    List<int> ids,
    bool selectAll,
    BuildContext context,
    EnterRoomModel roomModel,
    String secretKey,
  ) async {
    if (Places.entries('share.send').isEmpty) return;
    final message =
        'share_room:$secretKey:${roomModel.roomName}\n:${roomModel.id!}:Room';
    final audience = ids.isEmpty ? 'all' : (selectAll ? 'allExcept' : 'only');

    AppToast.show(context, '', tone: AppToastTone.success, loading: true);
    final answer = await Places.call('share.send', {
      'audience': audience,
      'userIds': ids,
      'message': message,
      'mediaUrl': roomModel.roomCover ?? '',
    });
    if (!context.mounted) return;
    if (answer == null || answer['ok'] != true) {
      AppToast.error(context, '${answer?['message'] ?? ''}');
      return;
    }
    AppToast.success(context, StringManager.success.tr());
    Navigator.pop(context);
  }
}

import 'package:general/src/features/room_emoji/room_emoji_strings.dart';
import 'package:general/src/features/room_emoji/presentation/buttons/emojie_widget.dart';
import 'package:general/src/features/room/room.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/services/connectivity_service.dart';

class EmoijeButton extends StatelessWidget {
  const EmoijeButton({super.key});

  @override
  Widget build(BuildContext context) {
    return AppIconButton(
      icon: Icons.emoji_emotions,
      onCover: true,
      semanticLabel: RoomEmojiStrings.emojis.tr(),
      onPressed: () {
        if (ConnectivityService().isConnected == true) {
          showAppBottomSheet(context, bare: true, child: EmojieWidget(
              userId: MyDataModel.getInstance().id.toString(),
              roomId: RoomData.instance.room.id.toString(),
            ),
          );
        } else {
          AppToast.error(context, RoomEmojiStrings.pleaseCheckInternet.tr());
        }
      },
    );
  }
}

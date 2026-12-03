import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/chats/api.dart';
import '../chat_friend_picker_screen.dart';
import 'package:general/src/features/chats/chat_strings.dart';

/// Whether the chats list draws the floating new-chat button: the chrome around it says so (the mico looks have none and start a chat from the list's menu).
bool chatsShowsNewChatButton() => !Places.flag('layout.chrome', 'hidesNewChatButton');

class NewChatFab extends StatelessWidget {
  const NewChatFab({super.key});

  @override
  Widget build(BuildContext context) {
    return AppFab(
      icon: Icons.chat,
      semanticLabel: ChatStrings.newChat.tr(),
      onPressed: () => showNewChatSheet(context),
    );
  }
}

/// The sheet that starts a chat: a person from the friends list, and whatever else the chats module offers (a group, a channel).
void showNewChatSheet(BuildContext context) {
  showAppOptionsSheet(
    context,
    options: [
      AppSheetOption(
        icon: Icons.person_outline,
        label: ChatStrings.newChat.tr(),
        onTap: () => Navigator.push(
          context,
          MaterialPageRoute(builder: (_) => const ChatFriendPickerScreen()),
        ),
      ),
      for (final action in chatNewActionSlot.visible())
        AppSheetOption(
          icon: action.builder.icon,
          label: action.builder.label(),
          onTap: () => action.builder.onTap(context),
        ),
    ],
  );
}

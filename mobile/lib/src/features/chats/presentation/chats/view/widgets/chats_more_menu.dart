import 'package:general/src/features/chats/chat_strings.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/chats/presentation/chats/view/media_settings_screen.dart';
import 'package:general/src/features/chats/presentation/chats/view/widgets/new_chat_fab.dart';

class ChatsMoreMenu extends StatelessWidget {
  const ChatsMoreMenu({super.key});

  @override
  Widget build(BuildContext context) {
    return AppIconButton(
      key: const ValueKey('chats_more_button'),
      color: AppRole.onBar,
      icon: Icons.more_vert,
      semanticLabel: StringManager.more.tr(),
      onPressed: () => showAppOptionsSheet(
        context,
        options: [
          if (!chatsShowsNewChatButton())
            AppSheetOption(
              icon: Icons.add_comment_outlined,
              label: ChatStrings.newChat.tr(),
              onTap: () => showNewChatSheet(context),
            ),
          AppSheetOption(
            icon: Icons.image_outlined,
            label: ChatStrings.mediaSettings.tr(),
            onTap: () => Navigator.push(
              context,
              MaterialPageRoute(builder: (_) => const MediaSettingsScreen()),
            ),
          ),
        ],
      ),
    );
  }
}

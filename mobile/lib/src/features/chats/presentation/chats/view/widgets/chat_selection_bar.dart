import 'package:general/src/core/index.dart';
import 'package:general/src/features/chats/chat_strings.dart';

/// The bar that takes the place of the chats header while rows are selected: back, how many, and the commands the chat has for them.
class ChatSelectionBar extends StatelessWidget {
  const ChatSelectionBar({
    super.key,
    required this.count,
    required this.allPinned,
    required this.onBack,
    required this.onPin,
    this.onDelete,
    this.onMore,
  });

  final int count;
  final bool allPinned;
  final VoidCallback onBack;
  final VoidCallback onPin;

  /// Null when a conversation that cannot be deleted from here (a group, a channel) is among the selected.
  final VoidCallback? onDelete;

  /// Null when there are no more commands for what is selected.
  final VoidCallback? onMore;

  @override
  Widget build(BuildContext context) {
    final ink = AppRole.textPrimary;
    return Container(
      key: const ValueKey('chat_selection_bar'),
      height: kToolbarHeight + MediaQuery.paddingOf(context).top,
      padding: EdgeInsets.only(top: MediaQuery.paddingOf(context).top),
      color: AppRole.surface,
      child: Row(
        children: [
          AppIconButton(
            key: const ValueKey('chat_selection_back'),
            icon: Icons.arrow_back,
            semanticLabel: ChatStrings.cancelSelection.tr(),
            onPressed: onBack,
          ),
          Text('$count', style: context.titleLarge.w600.colorExt(ink)),
          const Spacer(),
          AppIconButton(
            key: const ValueKey('chat_selection_pin'),
            semanticLabel: (allPinned ? ChatStrings.unpinChat : ChatStrings.pinChat).tr(),
            icon: allPinned ? Icons.push_pin : Icons.push_pin_outlined,
            onPressed: onPin,
          ),
          if (onDelete != null)
            AppIconButton(
              key: const ValueKey('chat_selection_delete'),
              semanticLabel: ChatStrings.deleteChatAction.tr(),
              icon: Icons.delete_outline,
              onPressed: onDelete,
            ),
          if (onMore != null)
            AppIconButton(
              key: const ValueKey('chat_selection_more'),
              semanticLabel: StringManager.more.tr(),
              icon: Icons.more_vert,
              onPressed: onMore,
            ),
        ],
      ),
    );
  }
}

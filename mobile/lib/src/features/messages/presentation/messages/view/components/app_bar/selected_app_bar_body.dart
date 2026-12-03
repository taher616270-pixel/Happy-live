part of 'package:general/src/features/messages/presentation/messages/view/messages_page.dart';

class _SelectedAppBarBody extends StatelessWidget implements PreferredSizeWidget {
  const _SelectedAppBarBody({required this.bloc});

  final ToggleAppBarBloc bloc;

  @override
  Size get preferredSize => const Size.fromHeight(kToolbarHeight);

  /// What the selection can do, for the app bar and for the bar a long press brings up (one list, so they never differ).
  static List<MessageAction> actionsOf(BuildContext context, ToggleAppBarBloc bloc) {
    final MessageData? only = bloc.state.counter == 1 ? bloc.state.messageSelectionMap.values.first : null;
    final String text = (only?.message ?? '').trim();
    return [
      if (bloc.state.counter == 1)
        MessageAction(
          icon: Icons.reply,
          label: ChatStrings.replyAction.tr(),
          onTap: () => bloc.add(const ShowReplayBoxEvent(isReplying: true)),
        ),
      if (_forwardable(bloc).isNotEmpty)
        MessageAction(
          icon: Icons.forward,
          label: ChatStrings.forwardAction.tr(),
          onTap: () async {
            final ids = _forwardable(bloc);
            if (await ChatForwardSheet.show(context, ids)) bloc.add(const ToggleAppBarEvent(isToggle: false));
          },
        ),
      if (text.isNotEmpty)
        MessageAction(
          icon: Icons.copy,
          label: ChatStrings.copyAction.tr(),
          onTap: () {
            Clipboard.setData(ClipboardData(text: text));
            AppToast.success(context, ChatStrings.copied.tr());
            bloc.add(const ToggleAppBarEvent(isToggle: false));
          },
        ),
      if (only != null &&
          !MessageEditor.isSaving(int.tryParse(only.messageId ?? '') ?? 0) &&
          MessageEditRule.allowedOnScreen(
            isMine: Methods.isMe(only.senderId ?? ''),
            type: only.messageType,
            body: only.message,
            sentAtIso: only.createdAt,
          ))
        MessageAction(
          icon: Icons.edit_outlined,
          label: ChatStrings.editAction.tr(),
          onTap: () => _edit(context, bloc, only),
        ),
      MessageAction(
        icon: Icons.delete_outline,
        label: ChatStrings.deleteLabel.tr(),
        danger: true,
        onTap: () => showDeleteDialog(
          context,
          onDeleteForEveryone: () => _delete(context, bloc, forEveryone: true),
          onDeleteForMe: () => _delete(context, bloc, forEveryone: false),
        ),
      ),
    ];
  }

  /// "Edit": the sheet with the words; the message shows the change at once, the server is asked in the background, then the selection closes.
  static Future<void> _edit(BuildContext context, ToggleAppBarBloc bloc, MessageData message) async {
    final id = int.tryParse(message.messageId ?? '');
    if (id == null || id <= 0) return;
    await MessageEditSheet.showAndRetry(
      context,
      title: ChatStrings.editMessage.tr(),
      hint: ChatStrings.editMessageHint.tr(),
      saveLabel: ChatStrings.saveChanges.tr(),
      text: message.message ?? '',
      start: (text) => MessageEditor.save(serverMessageId: id, text: text),
    );
    bloc.add(const ToggleAppBarEvent(isToggle: false));
  }

  /// Server ids of the selected messages that can be sent on (kept in the order they were written).
  static List<int> _forwardable(ToggleAppBarBloc bloc) => (bloc.messagesId().where((id) => id > 0).toList())..sort();

  static void _delete(BuildContext context, ToggleAppBarBloc bloc, {required bool forEveryone}) {
    di<FetchMessagesBloc>().add(
      LocalDeleteMessagesEvent(
        params: FetchMessagesParamsUC(messageIds: bloc.messagesId()),
        forEveryone: forEveryone,
      ),
    );
    context.popRoute();
  }

  @override
  Widget build(BuildContext context) {
    return AppConversationHeader(
      title: '${bloc.state.counter}',
      leading: AppHeaderAction(
        icon: Icons.close,
        semanticLabel: ChatStrings.closeAction.tr(),
        onPressed: () => bloc.add(const ToggleAppBarEvent(isToggle: false)),
      ),
      actions: [
        for (final action in actionsOf(context, bloc))
          AppHeaderAction(icon: action.icon, semanticLabel: action.label, onPressed: action.onTap),
      ],
    );
  }
}

part of 'package:general/src/features/messages/presentation/messages/view/messages_page.dart';

/// The top bar of the one-to-one chat: the kit's [AppConversationHeader] with the peer's picture and name, and under the name
/// typing, online or last seen. A tap on the title block opens the full profile.
class PrivateConversationHeader extends StatelessWidget implements PreferredSizeWidget {
  const PrivateConversationHeader({super.key, required this.params, this.actions = const []});

  final MessagesParameter params;
  final List<Widget> actions;

  @override
  Size get preferredSize => const Size.fromHeight(kToolbarHeight);

  String _lastSeenLabel(String? iso) {
    final rel = RelativeTime.fromIso(iso);
    if (rel == null) return StringManager.offline.tr();
    return MessagesStrings.lastSeenWithValue.tr(namedArgs: {'time': rel});
  }

  AppConversationHeader _bar(BuildContext context, String? subtitle) => AppConversationHeader(
    title: params.name,
    subtitle: subtitle,
    avatar: ClipOval(child: UserImage(image: params.image, displayName: params.name, imageSize: AppSize.avatarSm)),
    onTap: () => openFullProfile(context, params.userId),
    actions: actions,
  );

  @override
  Widget build(BuildContext context) {
    if (Methods.isMe(params.userId)) return _bar(context, null);
    return BlocBuilder<UserOnlineBloc, UserOnlineState>(
      bloc: di<UserOnlineBloc>(),
      buildWhen: (prev, curr) => prev.online != curr.online || prev.lastSeen != curr.lastSeen,
      builder: (context, state) => ListenableBuilder(
        listenable: RelativeTimeTicker.instance,
        builder: (context, _) => PeerTypingBuilder(
          peerUserId: int.tryParse(params.userId) ?? 0,
          builder: (context, typing) => _bar(
            context,
            typing
                ? MessagesStrings.typing.tr()
                : state.online != 0
                    ? StringManager.online.tr()
                    : _lastSeenLabel(state.lastSeen),
          ),
        ),
      ),
    );
  }
}

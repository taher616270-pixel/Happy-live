part of 'package:general/src/features/messages/presentation/messages/view/messages_page.dart';

/// The body of a photo, a voice note or a video the way the one-to-one chat draws it, for the conversations of the addons
/// (a group draws its sender line and its frame itself).
class MessageMediaBody extends StatelessWidget {
  const MessageMediaBody({
    super.key,
    required this.entity,
    this.name = '',
    this.senderName,
    this.senderAvatar = '',
    this.nextVoice,
  });

  final MessagesEntity entity;
  final String name;

  /// Drawn above the message when it is from someone else in a group or a channel.
  final String? senderName;

  /// The picture of the sender, drawn on his voice notes; the voice note right after this message, started when a voice ends.
  final String senderAvatar;
  final VoiceRef? nextVoice;

  @override
  Widget build(BuildContext context) {
    final params = MessagesParameter(
      name: name,
      image: senderAvatar,
      userId: '${entity.userId}',
      hasColorName: false,
      extras: senderName == null ? const <String, Object?>{} : <String, Object?>{'senderName': senderName},
    );
    if (entity.type == 'voice') {
      return _MessageVoiceWidget(entity: entity, params: params, next: nextVoice);
    }
    if (entity.type == 'video') {
      return MessageVideoWidget(entity: entity, params: params);
    }
    if (entity.message != null && entity.message!.isNotEmpty) {
      return MessageImageAndTextWidget(entity: entity, params: params);
    }
    return _MessageImageWidget(entity: entity, params: params);
  }
}

/// A shared item (a reel, a room, ...) that reached a one-to-one chat as the share wire in the words of the message, whatever the
/// message type is (a share sent with a cover arrives as a photo whose words are the wire). The feature that owns the kind gives
/// the card (`chat.shared_item` data `card`: title, cover, onTap) and the way to open it (`open`); the chat names none of them.
class SharedItemCardMessage extends StatelessWidget {
  const SharedItemCardMessage._({required this.entity, required this.params, required this.share, required this.entry});

  final MessagesEntity entity;
  final MessagesParameter params;
  final ShareWire share;
  final PlaceEntry entry;

  /// The card of this message, or null when its words are not a share or no installed feature draws that kind.
  static SharedItemCardMessage? of(MessagesEntity entity, MessagesParameter params) {
    final share = ShareWire.parse(entity.message);
    final entry = share == null ? null : Places.entry('chat.shared_item', share.kind);
    if (share == null || entry == null || entry.get<Widget Function(String, String?, VoidCallback?)>('card') == null) return null;
    return SharedItemCardMessage._(entity: entity, params: params, share: share, entry: entry);
  }

  @override
  Widget build(BuildContext context) {
    final card = entry.get<Widget Function(String, String?, VoidCallback?)>('card')!;
    return _MessageShell(
      entity: entity,
      params: params,
      child: card(
        share.title,
        entity.albums?.file,
        () => entry.get<Future<void> Function(BuildContext, String)>('open')?.call(context, share.id),
      ),
    );
  }
}

class CardMessageBody extends StatelessWidget {
  const CardMessageBody({
    required this.entity,
    required this.params,
    required this.isLastMessage,
    this.nextVoice,
  });
  final MessagesEntity entity;
  final MessagesParameter params;
  final bool isLastMessage;
  final VoiceRef? nextVoice;
  @override
  Widget build(BuildContext context) {
    return GestureDetector(
      onTap: () {
        if (di<SendMessagesBloc>().state.reqState.isLoading) return;
        _onTap();
      },
      onLongPressStart: (details) {
        if (di<SendMessagesBloc>().state.reqState.isLoading) return;
        _onLongPress(context, details.globalPosition);
      },
      behavior: HitTestBehavior.translucent,

      child: BlocSelector<ToggleAppBarBloc, ToggleAppBarState, bool>(
        bloc: di<ToggleAppBarBloc>(),
        selector: (state) =>
            state.messageSelectionMap[entity.id]?.isSelected == true,
        builder: (context, isSelected) => Container(
          clipBehavior: Clip.none,
          color: isSelected
              ? Methods.isMe('${entity.userId}')
                  ? AppRole.textSecondary.withValues(alpha: (0.3))
                  : AppRole.accent.withValues(alpha: (0.3))
              : ColorManager.transparent,
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              _bubble(),
              if (entity.messageState == MessageState.error &&
                  Methods.isMe('${entity.userId}'))
                _FailedSendRow(entity: entity),
            ],
          ),
        ),
      ),
    );
  }

  Widget _bubble() {
    final sharedItem = SharedItemCardMessage.of(entity, params);
    if (sharedItem != null) return sharedItem;
    return entity.type == "img" || entity.type == "gif"
            ? entity.message != null && entity.message!.isNotEmpty
                ? MessageImageAndTextWidget(
                    entity: entity,
                    params: params,
                  )
                : _MessageImageWidget(
                    entity: entity,
                    params: params,
                  )
            : entity.type == "voice"
                ? _MessageVoiceWidget(
                    entity: entity,
                    params: params,
                    next: nextVoice,
                  )
                : entity.type == "video"
                    ? MessageVideoWidget(
                        entity: entity,
                        params: params,
                      )
                    : Places.entry('chat.message_renderers', entity.type ?? '') != null
                        ? PlaceView(
                            'chat.message_renderers',
                            id: entity.type ?? '',
                            args: {
                              'id': '${entity.id}',
                              'senderId': '${entity.userId}',
                              'type': entity.type ?? '',
                              'body': entity.message ?? '',
                              'isMine': Methods.isMe('${entity.userId}'),
                              'isLast': isLastMessage,
                              'createdAt': entity.createdAt ?? '',
                              'status': entity.status ?? '',
                              'mediaUrl': entity.albums?.file,
                              'peerImage': params.image,
                              'peerName': params.name,
                              'replyPreview': entity.replay == null
                                  ? null
                                  : ConversationReplyQuote(
                                      entity: entity,
                                      mine: Methods.isMe('${entity.userId}'),
                                      otherName: params.name,
                                    ),
                            },
                          )
                        : entity.type == 'unsupported'
                            ? UnsupportedMessageBubble(
                                isMe: Methods.isMe('${entity.userId}'),
                                createdAt: entity.createdAt ?? '',
                              )
                            : _MessageTextWidget(
                                entity: entity,
                                params: params,
                              );
  }

  void _toggleSelected() {
    di<ToggleAppBarBloc>().add(
      SelectedMessagesEvent(
        messageId: '${entity.id}',
        message: '${entity.message}',
        url: entity.albums?.file == '' ? '' : EndPoints.getImage(entity.albums?.file ?? ""),
        senderId: '${entity.userId}',
        messageType: '${entity.type}',
        createdAt: entity.createdAt,
      ),
    );
  }

  void _onTap() {
    if (di<ToggleAppBarBloc>().state.counter > 0) _toggleSelected();
  }

  Future<void> _onLongPress(BuildContext context, Offset position) async {
    final bloc = di<ToggleAppBarBloc>();
    bloc.add(const ToggleAppBarEvent(isToggle: true));
    if (bloc.state.messageSelectionMap[entity.id]?.isSelected != true) _toggleSelected();
    await Future<void>.delayed(Duration.zero);
    if (!context.mounted) return;
    MessageActionsBar.show(
      context,
      position: position,
      actions: _SelectedAppBarBody.actionsOf(context, bloc),
      picked: ReactController.instance.emotionPicked(entity),
      onReact: (Emotions emotion) => ReactController.instance.handlePressed(entity, emotion),
    );
  }
}

part of 'package:general/src/features/messages/presentation/messages/view/messages_page.dart';

AppMessageStatus _shellStatus(MessagesEntity e) {
  if (e.messageState == MessageState.sending) return AppMessageStatus.sending;
  if (e.messageState == MessageState.error) return AppMessageStatus.failed;
  switch (e.status) {
    case 'seen':
      return AppMessageStatus.read;
    case 'delivered':
    case 'received':
      return AppMessageStatus.delivered;
    default:
      return AppMessageStatus.sent;
  }
}

/// The time of a message, led by "Edited" when its words were changed after it was sent: the one-to-one chat, a group and a channel
/// say it the same way.
abstract final class MessageTimeLabel {
  static String of(MessagesEntity entity, {bool deleted = false}) {
    final time = Methods.utcToLocal(entity.createdAt ?? '', format: MessageClock.format);
    return entity.edited && !deleted ? '${ChatStrings.editedLabel.tr()} · $time' : time;
  }
}

/// The one shell every kind of one-to-one message sits in: the kit's [AppMessageShell] with the time, the delivery state,
/// the quoted reply and the reactions of the message filled in. What the message holds is [child].
class _MessageShell extends StatelessWidget {
  const _MessageShell({
    required this.entity,
    required this.params,
    required this.child,
    this.padded = true,
  });

  final MessagesEntity entity;
  final MessagesParameter params;
  final Widget child;
  final bool padded;

  @override
  Widget build(BuildContext context) {
    final bool isMe = Methods.isMe('${entity.userId}');
    return Padding(
      padding: EdgeInsets.symmetric(horizontal: AppSpace.sm.w),
      child: AppMessageShell(
        mine: isMe,
        time: MessageTimeLabel.of(entity),
        status: isMe ? _shellStatus(entity) : null,
        senderName: params.extras['senderName'] as String?,
        replyTo: ForwardedAndReply.of(
          entity: entity,
          mine: isMe,
          quote: entity.replay == null ? null : ConversationReplyQuote(entity: entity, mine: isMe, otherName: params.name),
        ),
        reactions: ReactController.reactionsFor(entity, myId: MyDataModel.getInstance().id),
        padded: padded,
        child: child,
      ),
    );
  }
}

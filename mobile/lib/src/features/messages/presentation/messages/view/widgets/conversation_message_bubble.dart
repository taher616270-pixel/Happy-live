part of 'package:general/src/features/messages/presentation/messages/view/messages_page.dart';

/// The quoted message inside a reply, the same in the one-to-one chat, a group and a channel: the kit's [AppMessageReply]
/// with the author and a line that says what was quoted (the text, or "Photo" / "Voice" / "Video"). [otherName] is the
/// author when it is not me.
class ConversationReplyQuote extends StatelessWidget {
  const ConversationReplyQuote({super.key, required this.entity, required this.mine, required this.otherName});

  final MessagesEntity entity;
  final bool mine;
  final String otherName;

  static String lineOf(String? type, String? body) {
    switch (type) {
      case 'img':
        return StringManager.photo.tr();
      case 'voice':
        return ChatStrings.voice.tr();
      case 'video':
        return ChatStrings.video.tr();
    }
    final glyph = MessageContentType.previewLineOfListWire(type ?? '');
    return glyph.isNotEmpty ? glyph : (ShareWire.previewText(body) ?? body ?? '');
  }

  @override
  Widget build(BuildContext context) {
    final replay = entity.replay;
    if (replay == null) return const SizedBox.shrink();
    final bool quotedMine = Methods.isMe('${replay.messageUserId}');
    final jump = ReplyJumpScope.of(context);
    final target = replay.messageId;
    return AppMessageReply(
      key: const ValueKey('conversation_reply'),
      author: quotedMine ? ChatStrings.you.tr() : otherName,
      text: lineOf(replay.messageType, replay.message),
      mine: mine,
      onTap: jump == null || target == null ? null : () => jump(target),
    );
  }
}

/// The card a shared item (a reel, a channel, whatever a feature shares) is drawn as inside a message. Data only: the caller says what
/// it is called and what a tap does.
class ConversationShareCard extends StatelessWidget {
  const ConversationShareCard({
    super.key,
    required this.label,
    required this.icon,
    required this.title,
    required this.hint,
    required this.accent,
    this.onTap,
  });

  final String label;
  final IconData icon;
  final String title;
  final String hint;
  final bool accent;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    return GestureDetector(
      onTap: onTap,
      child: Container(
        width: 220.w,
        padding: EdgeInsets.all(AppSpace.md.w),
        decoration: BoxDecoration(
          borderRadius: BorderRadius.circular(AppRadius.md.r),
          gradient: LinearGradient(colors: [AppRole.accent, AppRole.accent.withValues(alpha: 0.7)]),
        ),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          mainAxisSize: MainAxisSize.min,
          children: [
            AppChip(label: label, icon: icon, tone: accent ? AppChipTone.accent : AppChipTone.neutral),
            SizedBox(height: AppSpace.sm.h),
            Text(title, maxLines: 2, overflow: TextOverflow.ellipsis, style: context.bodyMedium.w700.colorExt(AppRole.onAccent)),
            SizedBox(height: AppSpace.sm.h),
            Text(hint, style: context.bodySmall.colorExt(AppRole.onAccent)),
          ],
        ),
      ),
    );
  }
}

/// "Forwarded" over a message sent on from another conversation, then the quoted reply if there is one: the one thing the shell's
/// reply slot holds. Null when there is neither.
class ForwardedAndReply {
  const ForwardedAndReply._();

  static Widget? of({required MessagesEntity entity, required bool mine, Widget? quote}) {
    if (!entity.forwarded) return quote;
    final Color ink = mine ? AppRole.onAccent : AppRole.textSecondary;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      mainAxisSize: MainAxisSize.min,
      children: [
        Row(
          key: const ValueKey('forwarded_label'),
          mainAxisSize: MainAxisSize.min,
          children: [
            Icon(Icons.forward, size: 13, color: ink),
            SizedBox(width: AppSpace.xs.w),
            Builder(builder: (context) => Text(ChatStrings.forwardedLabel.tr(), style: context.bodySmall.italic.colorExt(ink))),
          ],
        ),
        if (quote != null) quote,
      ],
    );
  }
}

/// One message of a group or a channel, drawn exactly like one of the one-to-one chat: the kit's [AppMessageShell] (side, time,
/// delivery mark, sender line, quoted reply, reactions) around the text, or the very media widgets the private chat uses
/// (photo, voice, video). The group and the channel give it data and callbacks; neither draws a bubble of its own.
class ConversationMessageBubble extends StatelessWidget {
  const ConversationMessageBubble({
    super.key,
    required this.message,
    required this.isMe,
    required this.showSender,
    required this.senderName,
    required this.senderAvatar,
    required this.memberName,
    required this.showReadReceipt,
    required this.readByText,
    required this.onRetry,
    required this.replyLabel,
    required this.deleteLabel,
    this.forwardLabel = '',
    this.onReply,
    this.onForward,
    this.onDelete,
    this.onReact,
    this.extraOptions = const [],
    this.shareCard,
    this.nextMessage,
    this.senderUserId,
  });

  final Message message;
  final bool isMe;

  /// The person who wrote it, in a group: his picture opens his full profile, and carries the ring of his status when the status add-on is installed. Null (a channel) leaves the picture plain.
  final int? senderUserId;

  /// The message right after this one (a voice note ends and the one after it starts by itself), or null for the newest.
  final Message? nextMessage;

  /// True on the first message of a run of one sender: his picture and his name show.
  final bool showSender;
  final String senderName;
  final String senderAvatar;

  /// Name of a member by id (the author of a quoted message).
  final String Function(int? userId) memberName;
  final bool showReadReceipt;
  final String? readByText;
  final VoidCallback onRetry;
  final String replyLabel;
  final String deleteLabel;
  final String forwardLabel;
  final VoidCallback? onReply;
  final VoidCallback? onForward;
  final VoidCallback? onDelete;
  final ValueChanged<String>? onReact;

  /// Entries a feature adds to the long-press sheet after reply (the channel's pin).
  final List<MessageAction> extraOptions;

  /// Draws a shared item; null (or a null result) leaves the text.
  final Widget? Function(BuildContext context, ShareWire share)? shareCard;

  bool get _pending => message.state == tables.MessageState.pending;
  bool get _failed => message.state == tables.MessageState.failed;
  bool get _media =>
      message.type == MessageContentType.image ||
      message.type == MessageContentType.audio ||
      message.type == MessageContentType.video;
  bool get _deleted =>
      message.deleteState == tables.MessageDeleteState.deletedForAll ||
      (message.deleteState == tables.MessageDeleteState.deletedForMe && isMe);

  MessagesEntity get _entity => DriftMessageMapper.toEntity(message, currentUserId: MyDataModel.getInstance().id ?? 0);

  VoiceRef? get _nextVoice {
    final n = nextMessage;
    if (n == null || n.type != MessageContentType.audio) return null;
    return VoiceRef.of(DriftMessageMapper.toEntity(n, currentUserId: MyDataModel.getInstance().id ?? 0), EndPoints.getImage);
  }

  AppMessageStatus? get _status {
    if (_failed) return AppMessageStatus.failed;
    if (_pending) return AppMessageStatus.sending;
    return message.serverSeq != null ? AppMessageStatus.sent : null;
  }

  /// The bar of the one-to-one chat: the reactions and the actions above the message, the first tap on one does it.
  void _actions(BuildContext context, Offset position, VoidCallback onClosed) {
    if (_deleted || _pending) {
      onClosed();
      return;
    }
    final actions = <MessageAction>[
      if (onReply != null) MessageAction(icon: Icons.reply, label: replyLabel, onTap: onReply!),
      if (onForward != null) MessageAction(icon: Icons.forward, label: forwardLabel, onTap: onForward!),
      ...extraOptions,
      if (onDelete != null) MessageAction(icon: Icons.delete_outline, label: deleteLabel, danger: true, onTap: onDelete!),
    ];
    if (actions.isEmpty && onReact == null) {
      onClosed();
      return;
    }
    MessageActionsBar.show(
      context,
      position: position,
      actions: actions,
      onReact: onReact == null ? null : (Emotions emotion) => onReact!(ReactController.keyOf(emotion)),
      onClosed: onClosed,
    );
  }

  @override
  Widget build(BuildContext context) {
    final String? sender = showSender && !isMe ? senderName : null;
    final Widget bubble = _media && !_deleted ? MessageMediaBody(
            entity: _entity,
            name: senderName,
            senderName: sender,
            senderAvatar: senderAvatar,
            nextVoice: _nextVoice) : _text(context, sender);
    bool selected = false;
    return StatefulBuilder(
      builder: (context, setSelected) => GestureDetector(
        behavior: HitTestBehavior.translucent,
        onLongPressStart: _deleted
            ? null
            : (d) {
                setSelected(() => selected = true);
                _actions(context, d.globalPosition, () {
                  if (context.mounted) setSelected(() => selected = false);
                });
              },
        child: ColoredBox(
          color: selected ? AppRole.accentSoft : AppRole.surface.withValues(alpha: 0),
          child: _row(bubble),
        ),
      ),
    );
  }

  Widget _row(Widget bubble) {
    return Builder(builder: (context) => Padding(
      padding: EdgeInsets.symmetric(horizontal: AppSpace.sm.w, vertical: AppSpace.xs.h),
      child: Column(
        crossAxisAlignment: isMe ? CrossAxisAlignment.end : CrossAxisAlignment.start,
        children: [
          Row(
            mainAxisAlignment: isMe ? MainAxisAlignment.end : MainAxisAlignment.start,
            crossAxisAlignment: CrossAxisAlignment.end,
            children: [
              if (!isMe) _avatar(),
              if (!isMe) SizedBox(width: AppSpace.sm.w),
              Flexible(child: bubble),
            ],
          ),
          if (isMe) _statusLine(context),
        ],
      ),
    ));
  }

  Widget _avatar() {
    if (!showSender) return SizedBox(width: AppSize.avatarSm.w);
    final userId = senderUserId;
    if (userId == null) return ClipOval(child: UserImage(image: senderAvatar, displayName: senderName, imageSize: AppSize.avatarSm));
    return Builder(builder: (context) {
      final status = chatAvatarStatusSlot.visible().firstOrNull?.builder;
      final picture = ClipOval(
        child: UserImage(
          image: senderAvatar,
          displayName: senderName,
          imageSize: status == null ? AppSize.avatarSm : AppSize.avatarSm - ChatAvatarStatus.ringSpace(),
        ),
      );
      void profile() => openFullProfile(context, '$userId');
      if (status == null) {
        return GestureDetector(key: const ValueKey('conversation_sender_avatar'), behavior: HitTestBehavior.opaque, onTap: profile, child: picture);
      }
      return KeyedSubtree(
        key: const ValueKey('conversation_sender_avatar'),
        child: status.wrap(context, userId: userId, avatar: picture, otherwise: profile),
      );
    });
  }

  String _timeLabel(MessagesEntity entity) => MessageTimeLabel.of(entity, deleted: _deleted);

  /// The words of a text message. A share the chat has no card for is said in one line; any other text stays as written, so an invitation link reaches its card.
  Widget _text(BuildContext context, String? sender) {
    final entity = _entity;
    final share = ShareWire.parse(message.body);
    final Widget? card = !_deleted && share != null && shareCard != null ? shareCard!(context, share) : null;
    return AppMessageShell(
      mine: isMe,
      senderName: sender,
      time: _timeLabel(entity),
      status: isMe ? _status : null,
      replyTo: _deleted
          ? null
          : ForwardedAndReply.of(
              entity: entity,
              mine: isMe,
              quote: entity.replay != null
                  ? ConversationReplyQuote(entity: entity, mine: isMe, otherName: memberName(int.tryParse('${entity.replay!.messageUserId}')))
                  : null,
            ),
      reactions: _deleted ? const [] : ReactController.reactionsFor(entity, myId: MyDataModel.getInstance().id),
      child: _deleted
          ? _placeholder(context)
          : (card ?? ChatText(ShareWire.looksLikeShare(message.body) ? (ShareWire.previewText(message.body) ?? '') : message.body ?? '', mine: isMe, linkPreview: entity.linkPreview)),
    );
  }

  Widget _placeholder(BuildContext context) {
    final Color color = isMe ? AppRole.onAccent : AppRole.textSecondary;
    return Row(
      mainAxisSize: MainAxisSize.min,
      children: [
        AppIcon(Icons.block, size: 14, tone: isMe ? AppIconTone.onAccent : AppIconTone.secondary),
        SizedBox(width: AppSpace.xs.w),
        Flexible(
          child: Text(
            isMe ? ChatStrings.deletedThisMessage.tr() : ChatStrings.messageWasDeleted.tr(),
            style: context.bodyMedium.colorExt(color),
          ),
        ),
      ],
    );
  }

  Widget _statusLine(BuildContext context) {
    if (_failed) {
      return AppButton(
        label: ChatStrings.resendMessage,
        onPressed: onRetry,
        variant: AppButtonVariant.ghost,
        expand: false,
        leading: AppIcon(Icons.error_outline, size: 13, tone: AppIconTone.danger),
      );
    }
    if (showReadReceipt && !_pending && readByText != null) {
      return Padding(
        padding: EdgeInsetsDirectional.only(top: AppSpace.xs.h, end: AppSpace.xs.w),
        child: Text(readByText!, style: context.bodySmall.size(11).colorExt(AppRole.textSecondary)),
      );
    }
    return const SizedBox.shrink();
  }
}

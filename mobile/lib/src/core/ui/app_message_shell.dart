import 'package:general/src/core/index.dart';

/// Delivery state shown next to the time of a message of mine.
enum AppMessageStatus { sending, sent, delivered, read, failed }

/// One reaction chip under a message.
class AppReaction {
  const AppReaction({
    required this.emoji,
    required this.count,
    this.mine = false,
    this.glyph,
  });

  /// Identity of the reaction (passed to onReactionTap) and the text drawn when there is no [glyph].
  final String emoji;

  /// Drawn instead of [emoji] (an asset picture, for instance), so the look is the caller's.
  final Widget? glyph;
  final int count;
  final bool mine;
}

/// The shell of a chat message: side (mine / theirs, RTL aware), corners, the time and the
/// delivery state, a quoted reply and reactions. What the message holds (text, picture, voice,
/// video, card) is [child]; the child inherits the ink of the message. Nothing here sends or loads.
class AppMessageShell extends StatelessWidget {
  const AppMessageShell({
    super.key,
    required this.child,
    required this.mine,
    this.time,
    this.status,
    this.replyTo,
    this.reactions = const [],
    this.onReactionTap,
    this.onTap,
    this.onLongPress,
    this.padded = true,
    this.bare = false,
    this.senderName,
    this.senderColor,
    this.onSenderTap,
  });

  final Widget child;
  final bool mine;

  /// Who wrote it, drawn above the content of a message of the other side (never on mine). Null in a one-to-one chat.
  final String? senderName;

  /// Colour of [senderName]; null reads the accent text role. Pass a palette colour (e.g. one picked per sender), never a literal.
  final Color? senderColor;
  final VoidCallback? onSenderTap;
  final String? time;
  final AppMessageStatus? status;

  /// The quoted message, drawn above the content (build it with the kit; it is not tappable here).
  final Widget? replyTo;
  final List<AppReaction> reactions;
  final ValueChanged<String>? onReactionTap;
  final VoidCallback? onTap;
  final VoidCallback? onLongPress;

  /// False lets a picture or a video fill the message edge to edge.
  final bool padded;

  /// A message that is a card of its own: no bubble fill, no tail, no padding, no ripple. The [child] draws its own surface and edge;
  /// the shell keeps the side of the message ([mine] at the end of the line), the width limit, the sender name, the reactions, and the
  /// time and ticks row under the card on the same side. [padded] has no effect.
  final bool bare;

  IconData? _statusIcon() => switch (status) {
    AppMessageStatus.sending => Icons.schedule_rounded,
    AppMessageStatus.sent => Icons.check_rounded,
    AppMessageStatus.delivered => Icons.done_all_rounded,
    AppMessageStatus.read => Icons.done_all_rounded,
    AppMessageStatus.failed => Icons.error_outline_rounded,
    null => null,
  };

  @override
  Widget build(BuildContext context) {
    final Color fill = bare ? ColorManager.scaffoldBg : (mine ? AppRole.accent : AppRole.surfaceSunken);
    final Color ink = bare ? AppRole.textPrimary : (mine ? AppRole.onAccent : AppRole.textPrimary);
    // Time and ticks clear 4.5:1 on the message fill in light and dark.
    final Color soft = ColorManager.readableInk(
      mine && !bare ? AppRole.onAccent : AppRole.textSecondary,
      [fill],
    );
    final big = Radius.circular(AppRadius.lg.r);
    final tight = Radius.circular(AppRadius.sm.r / 2);
    final radius = BorderRadiusDirectional.only(
      topStart: big,
      topEnd: big,
      bottomStart: mine ? big : tight,
      bottomEnd: mine ? tight : big,
    );
    final IconData? statusIcon = mine ? _statusIcon() : null;
    final Color statusColor =
        status == AppMessageStatus.failed
            ? ColorManager.readableInk(
                mine && !bare ? AppRole.onAccent : AppRole.dangerText,
                [fill],
              )
            : (status == AppMessageStatus.read
                ? AppRole.messageReadTick
                : soft);
    final bool hasMeta = time != null || statusIcon != null;
    final bool edgeless = !padded || bare;
    final content = IntrinsicWidth(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        mainAxisSize: MainAxisSize.min,
        children: [
          if (senderName != null && !mine)
            Padding(
              padding: EdgeInsetsDirectional.only(
                bottom: AppSpace.xs.h,
                start: edgeless && !bare ? AppSpace.sm.w : 0,
                end: edgeless && !bare ? AppSpace.sm.w : 0,
                top: edgeless && !bare ? AppSpace.xs.h : 0,
              ),
              child: GestureDetector(
                key: const ValueKey('message_sender'),
                behavior: HitTestBehavior.opaque,
                onTap: onSenderTap,
                child: Text(
                  senderName!,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: AppText.caption(context, color: senderColor ?? AppRole.accentText).w600,
                ),
              ),
            ),
          if (replyTo != null)
            Padding(
              padding: EdgeInsetsDirectional.only(bottom: AppSpace.xs.h),
              child: replyTo,
            ),
          DefaultTextStyle.merge(
            style: context.bodyMedium.colorExt(ink),
            child: child,
          ),
          if (hasMeta)
            Padding(
              padding: EdgeInsetsDirectional.only(
                top: AppSpace.xs.h,
                start: edgeless && !bare ? AppSpace.sm.w : 0,
                end: edgeless && !bare ? AppSpace.sm.w : 0,
                bottom: edgeless && !bare ? AppSpace.xs.h : 0,
              ),
              child: Row(
                mainAxisAlignment: bare && !mine ? MainAxisAlignment.start : MainAxisAlignment.end,
                children: [
                  if (time != null)
                    Text(
                      time!,
                      style: context.bodySmall.colorExt(soft).size(AppText.minSize),
                    ),
                  if (statusIcon != null) ...[
                    SizedBox(width: AppSpace.xs.w),
                    Icon(
                      statusIcon,
                      size: 12.sp,
                      color: statusColor,
                    ),
                  ],
                ],
              ),
            ),
        ],
      ),
    );
    final message = bare
        ? GestureDetector(behavior: HitTestBehavior.translucent, onTap: onTap, onLongPress: onLongPress, child: content)
        : Material(
      color: fill,
      shape: RoundedRectangleBorder(borderRadius: radius),
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: onTap,
        onLongPress: onLongPress,
        child: Padding(
          padding:
              padded
                  ? EdgeInsetsDirectional.symmetric(
                    horizontal: AppSpace.md.w,
                    vertical: AppSpace.sm.h,
                  )
                  : EdgeInsets.zero,
          child: content,
        ),
      ),
    );
    return Align(
      alignment:
          mine
              ? AlignmentDirectional.centerEnd
              : AlignmentDirectional.centerStart,
      child: ConstrainedBox(
        constraints: BoxConstraints(
          maxWidth: MediaQuery.sizeOf(context).width * 0.78,
        ),
        child: Column(
          crossAxisAlignment:
              mine ? CrossAxisAlignment.end : CrossAxisAlignment.start,
          mainAxisSize: MainAxisSize.min,
          children: [
            message,
            if (reactions.isNotEmpty)
              Padding(
                padding: EdgeInsets.only(top: AppSpace.xs.h),
                child: AppReactionChips(reactions: reactions, onTap: onReactionTap),
              ),
          ],
        ),
      ),
    );
  }
}

/// The reaction chips under a message or a post: a wrap of rounded chips, mine highlighted. [onTap] gets the emoji.
class AppReactionChips extends StatelessWidget {
  const AppReactionChips({super.key, required this.reactions, this.onTap});

  final List<AppReaction> reactions;
  final ValueChanged<String>? onTap;

  @override
  Widget build(BuildContext context) {
    return Wrap(
      spacing: AppSpace.xs.w,
      runSpacing: AppSpace.xs.h,
      children: [
        for (final r in reactions)
          InkWell(
            key: ValueKey('reaction_${r.emoji}'),
            onTap: onTap == null ? null : () => onTap!(r.emoji),
            borderRadius: BorderRadius.circular(AppRadius.full.r),
            child: Container(
              padding: EdgeInsets.symmetric(horizontal: AppSpace.sm.w, vertical: AppSpace.xs.h),
              decoration: BoxDecoration(
                color: r.mine ? AppRole.accentSoft : AppRole.surface,
                border: Border.all(color: r.mine ? AppRole.accentEdge : AppRole.border),
                borderRadius: BorderRadius.circular(AppRadius.full.r),
              ),
              child: r.glyph == null
                  ? Text(
                      r.count > 1 ? '${r.emoji} ${r.count}' : r.emoji,
                      style: context.bodySmall.colorExt(AppRole.textPrimary),
                    )
                  : Row(
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        r.glyph!,
                        if (r.count > 1) ...[
                          SizedBox(width: AppSpace.xs.w),
                          Text('${r.count}', style: context.bodySmall.colorExt(AppRole.textPrimary)),
                        ],
                      ],
                    ),
            ),
          ),
      ],
    );
  }
}

/// The quoted message inside a reply: a bar at the start, the author and a line of the quoted text. [mine] is for a quote
/// inside a message filled with the accent. Pass it as [AppMessageShell.replyTo].
class AppMessageReply extends StatelessWidget {
  const AppMessageReply({super.key, required this.text, this.author, this.mine = false, this.onTap});

  final String text;
  final String? author;
  final bool mine;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final Color bar = mine ? AppRole.onAccent : AppRole.accentEdge;
    final Color ink = mine ? AppRole.onAccent : AppRole.textPrimary;
    return InkWell(
      onTap: onTap,
      child: Container(
        decoration: BoxDecoration(
          color: bar.withValues(alpha: 0.14),
          borderRadius: BorderRadius.circular(AppRadius.sm.r),
        ),
        child: IntrinsicHeight(
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Container(width: 3.w, color: bar),
              Flexible(
                child: Padding(
                  padding: EdgeInsets.symmetric(horizontal: AppSpace.sm.w, vertical: AppSpace.xs.h),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      if (author != null)
                        Text(author!, maxLines: 1, overflow: TextOverflow.ellipsis, style: AppText.caption(context, color: ink).w600),
                      Text(text, maxLines: 2, overflow: TextOverflow.ellipsis, style: AppText.caption(context, color: ink)),
                    ],
                  ),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

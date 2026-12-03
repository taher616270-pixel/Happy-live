import 'package:general/src/core/index.dart';

/// The unread count of a conversation row: the accent pill, grey when the conversation is muted, "99+" past 99.
class ChatUnreadPill extends StatelessWidget {
  const ChatUnreadPill({super.key, required this.count, this.muted = false});

  final int count;
  final bool muted;

  @override
  Widget build(BuildContext context) {
    if (count <= 0) return const SizedBox.shrink();
    return Container(
      constraints: BoxConstraints(minWidth: AppSpace.lg.w, minHeight: AppSpace.lg.h),
      padding: EdgeInsets.symmetric(horizontal: AppSpace.xs.w),
      alignment: Alignment.center,
      decoration: BoxDecoration(
        color: muted ? AppRole.textSecondary : AppRole.accent,
        borderRadius: BorderRadius.circular(AppRadius.full.r),
      ),
      child: Text(
        count > 99 ? '99+' : '$count',
        style: context.bodySmall.w600.size(AppText.minSize).colorExt(muted ? AppRole.surface : AppRole.onAccent),
      ),
    );
  }
}

/// The name of a conversation row: bold only while something in it is unread.
TextStyle chatRowNameStyle(BuildContext context, {required bool unread}) {
  final base = context.bodyLarge.colorExt(AppRole.textPrimary);
  return unread ? base.w700 : base.w400;
}

/// The time of a conversation row: the accent while something is unread, the quiet ink otherwise (and when muted).
Color chatRowTimeColor({required bool unread, bool muted = false}) =>
    unread && !muted ? AppRole.accentText : AppRole.textSecondary;

/// The frame of every row of the chats list: a tap, a long press that fires while the finger is still down, and the selection look
/// (the selection colour behind the row and a tick on the picture).
class ChatRowFrame extends StatelessWidget {
  const ChatRowFrame({super.key, required this.child, required this.onTap, this.onLongPress, this.selected = false});

  final Widget child;
  final VoidCallback? onTap;
  final VoidCallback? onLongPress;
  final bool selected;

  @override
  Widget build(BuildContext context) {
    return Material(
        color: selected ? AppRole.accentSoft : ColorManager.transparent,
        child: InkWell(
          onTap: onTap,
          onLongPress: onLongPress,
          child: Padding(
            padding: EdgeInsets.symmetric(horizontal: AppSpace.lg.w, vertical: AppSpace.xs.h),
            child: Stack(
            children: [
              child,
              if (selected)
                PositionedDirectional(
                  start: 44.h,
                  bottom: 4.h,
                  child: Container(
                    key: const ValueKey('chat_row_selected_tick'),
                    width: 20.h,
                    height: 20.h,
                    decoration: BoxDecoration(color: AppRole.accent, shape: BoxShape.circle),
                    child: Icon(Icons.check, size: 14.h, color: AppRole.onAccent),
                  ),
                ),
            ],
            ),
          ),
        ),
    );
  }
}

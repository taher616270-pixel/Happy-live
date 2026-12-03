import 'package:general/src/core/index.dart';

/// One notification of a list or a sheet: the title, a short stretch of the text, when it came, and a mark while
/// it is unread. [onTap] opens it. The notifications page and the notifications sheet draw this same row.
class AppNotificationTile extends StatelessWidget {
  const AppNotificationTile({
    super.key,
    required this.title,
    required this.time,
    this.body = '',
    this.unread = false,
    this.onTap,
    this.actions = const <Widget>[],
  });

  final String title;

  /// The text of the notification; only its first lines are drawn. Left out when it only repeats the title.
  final String body;

  /// Already worded ([appTimeAgo]).
  final String time;
  final bool unread;
  final VoidCallback? onTap;

  /// Buttons under the text (a feature's "Accept" / "Decline"); none = the row is only a line.
  final List<Widget> actions;

  @override
  Widget build(BuildContext context) {
    final showBody = body.trim().isNotEmpty && body.trim() != title.trim();
    return InkWell(
      onTap: onTap,
      child: Padding(
        padding: EdgeInsetsDirectional.symmetric(
          horizontal: AppSpace.lg.w,
          vertical: AppSpace.md.h,
        ),
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Padding(
              padding: EdgeInsetsDirectional.only(top: AppSpace.xs.h, end: AppSpace.md.w),
              child: Icon(
                Icons.notifications_none,
                size: AppSize.icon.w,
                color: unread ? AppRole.accentEdge : ColorManager.iconColor,
              ),
            ),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    title,
                    maxLines: 2,
                    overflow: TextOverflow.ellipsis,
                    style: context.bodyMedium
                        .size(15)
                        .colorExt(AppRole.textPrimary)
                        .copyWith(fontWeight: unread ? FontWeight.w700 : FontWeight.w500),
                  ),
                  if (showBody) ...[
                    SizedBox(height: AppSpace.xs.h),
                    Text(
                      body.trim(),
                      maxLines: 2,
                      overflow: TextOverflow.ellipsis,
                      style: context.bodyMedium.size(13).w400.colorExt(AppRole.textSecondary),
                    ),
                  ],
                  if (time.isNotEmpty) ...[
                    SizedBox(height: AppSpace.xs.h),
                    Text(
                      time,
                      style: context.bodyMedium.size(12).w400.colorExt(AppRole.textSecondary),
                    ),
                  ],
                  if (actions.isNotEmpty) ...[
                    SizedBox(height: AppSpace.sm.h),
                    Wrap(spacing: AppSpace.sm.w, runSpacing: AppSpace.sm.h, children: actions),
                  ],
                ],
              ),
            ),
            if (unread)
              Padding(
                padding: EdgeInsetsDirectional.only(start: AppSpace.sm.w, top: AppSpace.sm.h),
                child: Container(
                  key: const ValueKey('notification_unread_mark'),
                  width: 8.w,
                  height: 8.w,
                  decoration: BoxDecoration(color: AppRole.accentEdge, shape: BoxShape.circle),
                ),
              ),
          ],
        ),
      ),
    );
  }
}

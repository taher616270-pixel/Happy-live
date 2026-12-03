import 'package:general/src/core/index.dart';

/// A row that scrolls sideways, with an optional heading above it (an icon, a title, a small note): the trending posts, the statuses.
/// It takes the height of its items from [height] (a list that scrolls sideways has none of its own), starts and ends with a margin
/// so the first and the last item are not against the screen edge, and follows the screen's direction. Nothing loads here.
class AppHorizontalStrip extends StatelessWidget {
  const AppHorizontalStrip({
    super.key,
    this.title,
    this.subtitle,
    this.leading,
    required this.height,
    required this.itemCount,
    required this.itemBuilder,
    this.gap = AppSpace.sm,
    this.padding = AppSpace.md,
    this.heightByWidth = false,
  });

  final String? title;
  final String? subtitle;

  /// Before the title (an icon).
  final Widget? leading;

  /// Height of the scrolling row, in kit units.
  final double height;

  /// Scale [height] with the screen's width (`.w`) like its items do when they keep a proportion (the status card), not with its height.
  final bool heightByWidth;
  final int itemCount;
  final IndexedWidgetBuilder itemBuilder;

  /// Between two items, kit units.
  final double gap;

  /// Margin at the two ends of the row, kit units.
  final double padding;

  @override
  Widget build(BuildContext context) {
    return Column(
      key: const ValueKey('horizontal_strip'),
      crossAxisAlignment: CrossAxisAlignment.start,
      mainAxisSize: MainAxisSize.min,
      children: [
        if (title != null)
          Padding(
            padding: EdgeInsetsDirectional.only(start: AppSpace.md.w + 2.w, end: AppSpace.md.w + 2.w, bottom: AppSpace.sm.h),
            child: Row(
              children: [
                if (leading != null) ...[leading!, AppSpace.xs.wBox],
                Flexible(child: Text(title!, maxLines: 1, overflow: TextOverflow.ellipsis, style: AppText.title(context))),
                if (subtitle != null) ...[
                  AppSpace.sm.wBox,
                  Flexible(child: Text(subtitle!, maxLines: 1, overflow: TextOverflow.ellipsis, style: AppText.caption(context))),
                ],
              ],
            ),
          ),
        SizedBox(
          height: heightByWidth ? height.w : height.h,
          child: ListView.separated(
            scrollDirection: Axis.horizontal,
            padding: EdgeInsets.symmetric(horizontal: padding.w),
            itemCount: itemCount,
            separatorBuilder: (_, __) => SizedBox(width: gap.w),
            itemBuilder: itemBuilder,
          ),
        ),
      ],
    );
  }
}

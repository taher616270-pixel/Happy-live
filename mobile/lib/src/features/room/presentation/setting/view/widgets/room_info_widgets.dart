import 'package:general/src/features/room/room_colors.dart';
import 'package:general/src/core/index.dart';

/// Text of the whole screen. The page and its cards are always light, while
/// [PinnedColors.textPrimary] turns white under the server dark mode.
const Color roomInfoText = ColorManager.black;

/// Page tier of the room information screen: light grey, so the white cards
/// stand off it (same idea as the asri profile).
Color get roomInfoPageBg => PinnedColors.pageBg;

/// Spacing unit of the whole screen (app#195).
double get roomInfoGap => 16.w;

/// A white rounded card holding [children] separated by hairlines.
class RoomInfoGroup extends StatelessWidget {
  const RoomInfoGroup({required this.children, this.caption, super.key});

  final List<Widget> children;
  final String? caption;

  @override
  Widget build(BuildContext context) {
    final rows = <Widget>[];
    for (var i = 0; i < children.length; i++) {
      if (i > 0) {
        rows.add(AppDivider(indent: 64.w, color: ColorManager.gray.withValues(alpha: 0.25)));
      }
      rows.add(children[i]);
    }
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        if (caption != null)
          Padding(
            padding: EdgeInsetsDirectional.only(
                start: 4.w, bottom: 8.h),
            child: Text(
              caption!,
              style: context.bodySmall.w700.colorExt(PinnedColors.secondaryText),
            ),
          ),
        Container(
          width: double.infinity,
          clipBehavior: Clip.antiAlias,
          decoration: BoxDecoration(
            color: PinnedColors.card,
            borderRadius: BorderRadius.circular(AppRadius.lg.r),
          ),
          child: Column(children: rows),
        ),
      ],
    );
  }
}

/// One row of a [RoomInfoGroup]: a tinted icon, the title, the value shown IN
/// FULL under it (long names and notices wrap, they are never cut to a letter)
/// and the one chevron every tappable row shares.
class RoomInfoRow extends StatelessWidget {
  const RoomInfoRow({
    required this.icon,
    required this.title,
    this.value,
    this.valueWidget,
    this.trailing,
    this.onTap,
    super.key,
  });

  final IconData icon;
  final String title;
  final String? value;
  final Widget? valueWidget;
  final Widget? trailing;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final hasValue = value != null && value!.trim().isNotEmpty;
    return InkWell(
      onTap: onTap,
      child: Padding(
        padding: EdgeInsets.symmetric(horizontal: AppSpace.lg.w, vertical: AppSpace.md.h),
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Container(
              width: 36.w,
              height: 36.w,
              decoration: BoxDecoration(
                color: PinnedColors.gold.withValues(alpha: 0.18),
                shape: BoxShape.circle,
              ),
              child:
                  Icon(icon, size: 20.sp, color: RoomColors.roomGoldStrong),
            ),
            AppSpace.md.wBox,
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    title,
                    style: context.bodyMedium.w600
                        .size(15)
                        .colorExt(roomInfoText),
                  ),
                  if (hasValue) ...[
                    AppSpace.xs.hBox,
                    Text(
                      value!,
                      key: ValueKey('room_info_value_$title'),
                      style: context.bodyMedium.w400
                          .size(13)
                          .colorExt(PinnedColors.secondaryText)
                          .copyWith(height: 1.45),
                    ),
                  ],
                  if (valueWidget != null) ...[AppSpace.xs.hBox, valueWidget!],
                ],
              ),
            ),
            if (trailing != null) ...[AppSpace.sm.wBox, trailing!],
            if (onTap != null) ...[
              AppSpace.sm.wBox,
              SizedBox(
                height: 36.w,
                child: Center(
                  child: Icon(
                    Icons.arrow_forward_ios_rounded,
                    size: 14.sp,
                    color: PinnedColors.secondaryText,
                  ),
                ),
              ),
            ],
          ],
        ),
      ),
    );
  }
}

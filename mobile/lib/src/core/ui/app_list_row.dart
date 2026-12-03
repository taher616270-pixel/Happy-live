import 'dart:math' as math;

import 'package:general/src/core/index.dart';

/// One row of a list or settings screen: leading icon, title, optional description, and at the end either
/// a switch, a custom [trailing] or the direction-aware chevron.
///
/// Give [switchValue] and [onSwitch] to draw a switch; the row then toggles when tapped.
class AppListRow extends StatelessWidget {
  const AppListRow({
    super.key,
    required this.title,
    this.subtitle,
    this.icon,
    this.leading,
    this.trailing,
    this.value,
    this.onTap,
    this.switchValue,
    this.onSwitch,
    this.danger = false,
    this.chevron = true,
  });

  final String title;
  final String? subtitle;
  final IconData? icon;

  /// Replaces [icon] when the leading part is not a Material icon (an avatar, a network image).
  final Widget? leading;

  /// Drawn before the chevron (a value, a badge, a count).
  final Widget? trailing;

  /// The current value, one ellipsised line at the end of the row (a name, a bio); a row that edits a field. It is as wide as its text, and the
  /// title comes first: the value is cut before the title wraps, down to [_valueMinShare] of the row, where a title too long for the rest wraps.
  final String? value;
  final VoidCallback? onTap;
  final bool? switchValue;
  final ValueChanged<bool>? onSwitch;

  /// A destructive row (log out, delete): title and icon in the danger colour, no chevron.
  final bool danger;

  /// False hides the chevron on a row that has [onTap] but is not a drill-in.
  final bool chevron;

  /// The least of the row a [value] keeps, however long the title is.
  static const double _valueMinShare = 0.3;

  /// The most a [value] may take of a row [rowWidth] wide: what the title leaves of it on one line, and never less than [_valueMinShare] of the row.
  double _valueMax(BuildContext context, double rowWidth, TextStyle titleStyle, {required bool hasLead, required bool hasChevron}) {
    final painter = TextPainter(
      text: TextSpan(text: title, style: DefaultTextStyle.of(context).style.merge(titleStyle)),
      textDirection: Directionality.of(context),
      textScaler: MediaQuery.textScalerOf(context),
      maxLines: 1,
    )..layout();
    final titleWidth = painter.width;
    painter.dispose();
    final others = (hasLead ? AppSize.icon.w + AppSpace.md.w : 0) + AppSpace.sm.w + (hasChevron ? AppSpace.sm.w + 12.w : 0);
    return math.max(rowWidth * _valueMinShare, rowWidth - others - titleWidth - 1);
  }

  @override
  Widget build(BuildContext context) {
    final isSwitch = switchValue != null;
    final ink = danger ? AppRole.dangerText : AppRole.textPrimary;
    final VoidCallback? tap =
        isSwitch ? () => onSwitch?.call(!switchValue!) : onTap;
    final titleStyle = context.bodyMedium.size(15).w500.colorExt(ink);
    final lead = leading ??
        (icon == null
            ? null
            : Icon(icon,
                size: AppSize.icon.w,
                color: danger ? AppRole.dangerText : ColorManager.iconColor));
    return InkWell(
      onTap: tap,
      child: Padding(
        padding: EdgeInsetsDirectional.symmetric(
          horizontal: AppSpace.lg.w,
          vertical: AppSpace.md.h,
        ),
        child: ConstrainedBox(
          constraints: BoxConstraints(minHeight: AppSize.rowMin.h),
          child: LayoutBuilder(
            builder: (context, box) => Row(
              children: [
                if (lead != null) ...[
                  SizedBox(width: AppSize.icon.w, child: lead),
                  SizedBox(width: AppSpace.md.w),
                ],
                Expanded(
                  child: Column(
                    mainAxisSize: MainAxisSize.min,
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(title, style: titleStyle),
                      if (subtitle != null) ...[
                        SizedBox(height: AppSpace.xs.h),
                        Text(subtitle!, style: AppText.preview(context)),
                      ],
                    ],
                  ),
                ),
                if (value != null && value!.isNotEmpty) ...[
                  SizedBox(width: AppSpace.sm.w),
                  ConstrainedBox(
                    constraints: BoxConstraints(
                      maxWidth: _valueMax(
                        context,
                        box.maxWidth,
                        titleStyle,
                        hasLead: lead != null,
                        hasChevron: !isSwitch && chevron && !danger && onTap != null,
                      ),
                    ),
                    child: Text(
                      value!,
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: context.bodyMedium
                          .size(14)
                          .w400
                          .colorExt(AppRole.textSecondary),
                    ),
                  ),
                ],
                if (trailing != null) ...[
                  SizedBox(width: AppSpace.sm.w),
                  trailing!,
                ],
                if (isSwitch)
                  AppSwitch(value: switchValue!, onChanged: onSwitch)
                else if (chevron && !danger && onTap != null) ...[
                  SizedBox(width: AppSpace.sm.w),
                  ForwardChevron(size: 12.w, color: AppRole.textSecondary),
                ],
              ],
            ),
          ),
        ),
      ),
    );
  }
}

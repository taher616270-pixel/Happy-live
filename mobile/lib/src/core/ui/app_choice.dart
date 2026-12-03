import 'package:general/src/core/index.dart';

/// A checkbox in the kit accent. With [label] the whole line toggles.
class AppCheckbox extends StatelessWidget {
  const AppCheckbox({
    super.key,
    required this.value,
    required this.onChanged,
    this.label,
  });

  final bool value;
  final ValueChanged<bool>? onChanged;
  final String? label;

  @override
  Widget build(BuildContext context) {
    final box = SizedBox(
      width: AppSize.icon.w,
      height: AppSize.icon.w,
      child: Checkbox(
        value: value,
        onChanged: onChanged == null ? null : (v) => onChanged!(v ?? false),
        fillColor: WidgetStateProperty.resolveWith(
          (s) => s.contains(WidgetState.selected) ? AppRole.accent : Colors.transparent,
        ),
        checkColor: AppRole.onAccent,
        side: BorderSide(color: AppRole.borderStrong, width: 1.5),
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(AppRadius.sm / 2),
        ),
      ),
    );
    if (label == null) return box;
    return InkWell(
      onTap: onChanged == null ? null : () => onChanged!(!value),
      child: Padding(
        padding: EdgeInsets.symmetric(vertical: AppSpace.sm.h),
        child: Row(
          children: [
            box,
            SizedBox(width: AppSpace.md.w),
            Expanded(
              child: Text(
                label!,
                style: context.bodyMedium
                    .size(14)
                    .w400
                    .colorExt(AppRole.textPrimary),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

/// One option of a single-choice list: a radio mark and the label. The row is tappable as a whole.
class AppRadioRow extends StatelessWidget {
  const AppRadioRow({
    super.key,
    required this.label,
    required this.selected,
    required this.onTap,
    this.subtitle,
  });

  final String label;
  final String? subtitle;
  final bool selected;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    return Semantics(
      inMutuallyExclusiveGroup: true,
      checked: selected,
      child: InkWell(
        onTap: onTap,
        child: Padding(
          padding: EdgeInsetsDirectional.symmetric(
            horizontal: AppSpace.lg.w,
            vertical: AppSpace.md.h,
          ),
          child: ConstrainedBox(
            constraints: BoxConstraints(minHeight: AppSize.rowMin.h - 2 * AppSpace.md.h),
            child: Row(
              children: [
                Icon(
                  selected
                      ? Icons.radio_button_checked_rounded
                      : Icons.radio_button_unchecked_rounded,
                  size: AppSize.icon.w,
                  color: selected ? AppRole.accentEdge : AppRole.borderStrong,
                ),
                SizedBox(width: AppSpace.md.w),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        label,
                        style: context.bodyMedium
                            .size(15)
                            .w500
                            .colorExt(AppRole.textPrimary),
                      ),
                      if (subtitle != null)
                        Text(
                          subtitle!,
                          style: context.bodyMedium
                              .size(12)
                              .w400
                              .colorExt(AppRole.textSecondary),
                        ),
                    ],
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

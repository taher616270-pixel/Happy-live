import 'package:general/src/core/index.dart';

/// One switch of a settings list: a round [icon] (the tier colour when it is on offer, quiet when [lockedLabel] is set), a [title], a [subtitle] under it
/// and, at the end, one of three things:
///  - a [AppSwitch] when [value] is given ([onChanged] null shows it off-limits);
///  - a read-only mark ([statusLabel], with a check when [statusOn]) when there is no [value];
///  - the lock and [lockedLabel] ("Available in VIP 2") when the row is locked: the row then dims and nothing in it answers a tap.
/// It sits on the dark panel a tier page paints, so its inks are the dark look's in both looks. Rows are separated by a hairline ([divider]).
class AppSettingRow extends StatelessWidget {
  const AppSettingRow({
    super.key,
    this.icon,
    this.leading,
    required this.title,
    this.subtitle,
    this.value,
    this.onChanged,
    this.statusLabel,
    this.statusOn = true,
    this.lockedLabel,
    this.colors,
    this.divider = true,
  }) : assert(icon != null || leading != null, 'give an icon or a leading picture');

  /// Wraps a loaded picture so that, when it fails to load, the [fallback] icon is drawn in [color] in its place.
  static Widget leadingImage(Image image, IconData fallback, Color color) => Image(
        image: image.image,
        fit: BoxFit.cover,
        errorBuilder: (_, __, ___) => Center(child: Icon(fallback, size: 18.r, color: color)),
      );

  /// The round mark when the row has no picture of its own. One of [icon] and [leading] is needed.
  final IconData? icon;

  /// A picture for the round mark (an item's own image), drawn in the same 36 frame and clipped round; wins over [icon]. Build it with [leadingImage] to
  /// get the icon back if the picture does not load.
  final Widget? leading;
  final String title;
  final String? subtitle;
  final bool? value;
  final ValueChanged<bool>? onChanged;
  final String? statusLabel;
  final bool statusOn;

  /// Set: the row is locked and says where it opens up.
  final String? lockedLabel;
  final AppLevelColors? colors;
  final bool divider;

  bool get locked => lockedLabel != null;

  @override
  Widget build(BuildContext context) {
    final Color ink = AppRole.fixedDarkText;
    final Color edge = locked ? AppRole.fixedDarkBorder : (colors ?? AppLevelColors.roles()).color;
    final Widget trailing = locked
        ? Column(mainAxisSize: MainAxisSize.min, children: [
            Icon(Icons.lock_outline_rounded, size: 16.r, color: ink),
            Text(lockedLabel!, maxLines: 1, overflow: TextOverflow.ellipsis, style: context.bodySmall.size(12).w600.colorExt(ink)),
          ])
        : value != null
            ? AppSwitch(value: value!, onChanged: onChanged)
            : Row(mainAxisSize: MainAxisSize.min, children: [
                if (statusOn) Icon(Icons.check_rounded, size: 16.r, color: ink),
                if (statusOn) SizedBox(width: AppSpace.xs.w),
                if (statusLabel != null) Text(statusLabel!, style: context.bodyMedium.size(14).w600.colorExt(statusOn ? ink : AppRole.fixedDarkTextSecondary)),
              ]);
    return Semantics(
      container: true,
      label: [title, if (subtitle != null) subtitle!, if (locked) lockedLabel!].join(', '),
      child: DecoratedBox(
        decoration: BoxDecoration(border: divider ? Border(bottom: BorderSide(color: AppRole.fixedDarkBorder.withValues(alpha: 0.7))) : null),
        child: Padding(
          padding: EdgeInsets.symmetric(vertical: AppSpace.sm.h),
          child: Opacity(
            opacity: locked ? 0.62 : 1,
            child: Row(
              children: [
                Container(
                  width: 36.r,
                  height: 36.r,
                  decoration: BoxDecoration(shape: BoxShape.circle, border: Border.all(color: edge, width: 1.5)),
                  child: leading != null
                      ? ClipOval(child: SizedBox.expand(child: leading))
                      : Icon(icon, size: 18.r, color: locked ? AppRole.fixedDarkTextSecondary : edge),
                ),
                SizedBox(width: AppSpace.md.w),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      Text(title, maxLines: 1, overflow: TextOverflow.ellipsis, style: context.bodyMedium.size(15).w700.colorExt(ink)),
                      if (subtitle != null) Text(subtitle!, maxLines: 2, overflow: TextOverflow.ellipsis, style: context.bodySmall.size(13).colorExt(AppRole.fixedDarkTextSecondary)),
                    ],
                  ),
                ),
                SizedBox(width: AppSpace.sm.w),
                IgnorePointer(ignoring: locked, child: trailing),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

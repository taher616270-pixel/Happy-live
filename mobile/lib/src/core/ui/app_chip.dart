import 'package:general/src/core/index.dart';

/// Where a chip sits, which decides its fill.
enum AppChipTone {
  /// On a card or the page: a sunken fill.
  neutral,

  /// On a photo or a video: a black 55% scrim with a 1 px white 16% edge and white text.
  onCover,

  /// A highlighted state (live, selected): the accent fill.
  accent,
}

/// A small pill with an optional icon and a short label (a user ID, an age and gender, a live mark). It is as wide as
/// its content, never the width of its parent.
class AppChip extends StatelessWidget {
  const AppChip({super.key, required this.label, this.icon, this.tone = AppChipTone.neutral, this.translate = false}) : child = null;

  /// A chip that holds widgets (an icon and a name, a mark the features register) in place of a label. The tone sets the fill; the widgets
  /// take the ink from [IconTheme] and [DefaultTextStyle].
  const AppChip.child({super.key, required Widget this.child, this.tone = AppChipTone.neutral})
      : label = '',
        icon = null,
        translate = false;

  final String label;
  final Widget? child;
  final IconData? icon;
  final AppChipTone tone;

  /// True when [label] is a localisation key; an ID or a number stays as it is.
  final bool translate;

  @override
  Widget build(BuildContext context) {
    final (Color fill, Color ink) = switch (tone) {
      AppChipTone.neutral => (AppRole.surfaceSunken, AppRole.textPrimary),
      AppChipTone.onCover => (AppRole.coverScrimStrong, AppRole.onDark),
      AppChipTone.accent => (AppRole.accent, AppRole.onAccent),
    };
    return DecoratedBox(
      decoration: BoxDecoration(
        color: fill,
        borderRadius: BorderRadius.circular(AppRadius.full),
        border: tone == AppChipTone.onCover ? Border.all(color: AppRole.coverScrimBorder) : null,
      ),
      child: Padding(
        padding: EdgeInsets.symmetric(horizontal: AppSpace.sm.w, vertical: AppSpace.xs.h),
        child: child != null
            ? IconTheme(
                data: IconThemeData(color: ink, size: AppSize.iconSm.sp),
                child: DefaultTextStyle(style: AppText.micro(context, color: ink), child: child!),
              )
            : Row(
          mainAxisSize: MainAxisSize.min,
          children: [
            if (icon != null) ...[
              Icon(icon, size: AppSize.iconSm.sp, color: ink),
              SizedBox(width: AppSpace.xs.w),
            ],
            Flexible(
              child: Text(
                translate ? label.tr() : label,
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: AppText.micro(context, color: ink),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

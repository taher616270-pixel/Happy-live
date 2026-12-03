import 'package:general/src/core/index.dart';

/// The teaser of the next tier on a tier page: its [emblem], a small [caption] ("Next level"), its [title], a [tag] pill in the tier's pale colour
/// ("In the store") and, below, the icons of what it adds ([unlocks]) with a line saying so: [unlocksLead] in bold ("Unlocks 2 privileges:") then [unlocksItems].
/// It sits on the dark panel a tier page paints: dark look inks in both looks, the tier colours from [colors].
class AppNextLevelCard extends StatelessWidget {
  const AppNextLevelCard({
    super.key,
    required this.emblem,
    required this.caption,
    required this.title,
    this.tag,
    this.unlocks = const [],
    this.unlockMarks = const [],
    this.unlocksLead,
    this.unlocksItems,
    this.colors,
    this.onTap,
  });

  final Widget emblem;
  final String caption;
  final String title;
  final String? tag;
  final List<IconData> unlocks;

  /// The same marks as pictures (what the admin uploaded for each), drawn after [unlocks] in the same rings.
  final List<Widget> unlockMarks;
  final String? unlocksLead;
  final String? unlocksItems;
  final AppLevelColors? colors;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final AppLevelColors c = colors ?? AppLevelColors.roles();
    final Color ink = AppRole.fixedDarkText;
    final Color tagInk = ColorManager.readableInk(AppRole.fixedDarkBg, [c.light]);
    return Material(
      color: AppRole.fixedDarkSurface.withValues(alpha: 0.9),
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(AppRadius.lg.r), side: BorderSide(color: AppRole.fixedDarkBorder)),
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: onTap,
        child: Padding(
          padding: EdgeInsets.all(AppSpace.md.r),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(children: [
                SizedBox(width: 48.r, height: 48.r, child: emblem),
                SizedBox(width: AppSpace.md.w),
                Expanded(
                  child: Column(crossAxisAlignment: CrossAxisAlignment.start, mainAxisSize: MainAxisSize.min, children: [
                    Text(caption, maxLines: 1, overflow: TextOverflow.ellipsis, style: context.bodySmall.size(13).colorExt(AppRole.fixedDarkTextSecondary)),
                    Text(title, maxLines: 1, overflow: TextOverflow.ellipsis, style: context.bodyLarge.size(22).w800.colorExt(c.light)),
                  ]),
                ),
                if (tag != null)
                  DecoratedBox(
                    decoration: BoxDecoration(color: c.light, borderRadius: BorderRadius.circular(AppRadius.full.r)),
                    child: Padding(
                      padding: EdgeInsets.symmetric(horizontal: AppSpace.lg.w, vertical: AppSpace.sm.h),
                      child: Text(tag!, maxLines: 1, style: context.bodyMedium.size(14).w700.colorExt(tagInk)),
                    ),
                  ),
              ]),
              if (unlocks.isNotEmpty || unlockMarks.isNotEmpty || unlocksItems != null) ...[
                SizedBox(height: AppSpace.md.h),
                Row(crossAxisAlignment: CrossAxisAlignment.center, children: [
                  for (final IconData i in unlocks) _ring(Icon(i, size: 20.r, color: AppRole.fixedDarkTextSecondary)),
                  for (final Widget m in unlockMarks) _ring(m),
                  Expanded(
                    child: Text.rich(
                      TextSpan(children: [
                        if (unlocksLead != null) TextSpan(text: '$unlocksLead ', style: const TextStyle(fontWeight: FontWeight.w700)),
                        if (unlocksItems != null) TextSpan(text: unlocksItems),
                      ]),
                      maxLines: 2,
                      overflow: TextOverflow.ellipsis,
                      style: context.bodySmall.size(13).colorExt(ink),
                    ),
                  ),
                ]),
              ],
            ],
          ),
        ),
      ),
    );
  }

  /// One mark in its 36 dp ring.
  Widget _ring(Widget child) => Padding(
        padding: EdgeInsetsDirectional.only(end: AppSpace.sm.w),
        child: Container(
          width: 36.r,
          height: 36.r,
          alignment: Alignment.center,
          decoration: BoxDecoration(shape: BoxShape.circle, border: Border.all(color: AppRole.fixedDarkBorder, width: 1.5)),
          child: child,
        ),
      );
}

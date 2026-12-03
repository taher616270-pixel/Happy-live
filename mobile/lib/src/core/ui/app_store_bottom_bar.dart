import 'package:general/src/core/index.dart';

/// How the button of an [AppStoreBottomBar] looks: [primary] is the accent fill (buy), [light] the tier's pale fill (renew), [outlined] the quiet
/// outline (recharge: the buyer cannot afford it yet).
enum AppStoreAction { primary, light, outlined }

/// The bar under a store page: the [price] big with its [unit] ("coins") and a [currencyIcon] mark before it, a small line under it ([note]: the duration, or
/// the [shortfall] in the danger colour, which wins when both are given) and one button ([actionLabel]). It sits on the dark panel a tier page paints:
/// dark look inks in both looks; the pale fill of [AppStoreAction.light] is [AppLevelColors.light].
class AppStoreBottomBar extends StatelessWidget {
  const AppStoreBottomBar({
    super.key,
    required this.price,
    required this.actionLabel,
    required this.onAction,
    this.unit,
    this.currencyIcon,
    this.note,
    this.shortfall,
    this.action = AppStoreAction.primary,
    this.colors,
    this.loading = false,
  });

  final String price;
  final String? unit;
  final Widget? currencyIcon;
  final String? note;
  final String? shortfall;
  final String actionLabel;
  final VoidCallback? onAction;
  final AppStoreAction action;
  final AppLevelColors? colors;
  final bool loading;

  @override
  Widget build(BuildContext context) {
    final Color ink = AppRole.fixedDarkText;
    // The danger red lightened (same hue) until it reads 4.5:1 on the dark bar; white would lose the warning.
    final Color shortfallInk = ColorManager.fillForInk(AppRole.danger, AppRole.fixedDarkBg, minRatio: 4.6);
    final AppLevelColors c = colors ?? AppLevelColors.roles();
    final Color fill = switch (action) {
      AppStoreAction.primary => AppRole.accent,
      AppStoreAction.light => c.light,
      AppStoreAction.outlined => ColorManager.transparent,
    };
    final Color buttonInk = switch (action) {
      AppStoreAction.primary => AppRole.onAccent,
      AppStoreAction.light => ColorManager.readableInk(AppRole.fixedDarkBg, [c.light]),
      AppStoreAction.outlined => ink,
    };
    return DecoratedBox(
      decoration: BoxDecoration(color: AppRole.fixedDarkBg, border: Border(top: BorderSide(color: AppRole.fixedDarkBorder))),
      child: Padding(
        padding: EdgeInsets.symmetric(horizontal: AppSpace.lg.w, vertical: AppSpace.md.h),
        child: Row(
          children: [
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                mainAxisSize: MainAxisSize.min,
                children: [
                  Row(children: [
                    if (currencyIcon != null) ...[SizedBox(width: 26.r, height: 26.r, child: currencyIcon), SizedBox(width: AppSpace.sm.w)],
                    Flexible(child: Text(price, maxLines: 1, overflow: TextOverflow.ellipsis, style: context.bodyLarge.size(22).w800.colorExt(ink))),
                    if (unit != null) ...[SizedBox(width: AppSpace.xs.w), Text(unit!, style: context.bodySmall.size(12).colorExt(AppRole.fixedDarkTextSecondary))],
                  ]),
                  if (shortfall != null)
                    Text(shortfall!, maxLines: 1, overflow: TextOverflow.ellipsis, style: context.bodySmall.size(13).w600.colorExt(shortfallInk))
                  else if (note != null)
                    Text(note!, maxLines: 1, overflow: TextOverflow.ellipsis, style: context.bodySmall.size(12).colorExt(AppRole.fixedDarkTextSecondary)),
                ],
              ),
            ),
            SizedBox(width: AppSpace.md.w),
            Semantics(
              button: true,
              enabled: onAction != null && !loading,
              label: actionLabel,
              excludeSemantics: true,
              child: Material(
                color: fill,
                shape: RoundedRectangleBorder(
                  borderRadius: BorderRadius.circular(AppRadius.md.r),
                  side: action == AppStoreAction.outlined ? BorderSide(color: AppRole.accentEdge, width: 1.5) : BorderSide.none,
                ),
                clipBehavior: Clip.antiAlias,
                child: InkWell(
                  onTap: loading ? null : onAction,
                  child: ConstrainedBox(
                    constraints: BoxConstraints(minHeight: 46.h, minWidth: 116.w),
                    child: Padding(
                      padding: EdgeInsets.symmetric(horizontal: AppSpace.lg.w),
                      child: Center(
                        widthFactor: 1,
                        child: loading
                            ? SizedBox(width: 20.r, height: 20.r, child: CircularProgressIndicator(strokeWidth: 2.5, valueColor: AlwaysStoppedAnimation<Color>(buttonInk)))
                            : Text(actionLabel, maxLines: 1, overflow: TextOverflow.ellipsis, style: context.bodyMedium.size(16).w700.colorExt(buttonInk)),
                      ),
                    ),
                  ),
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

import 'package:general/src/core/index.dart';
import 'package:general/src/core/widgets/app_num_text.dart';

/// The ink on the accent fill of the balance card: [AppRole.onAccent] where it reads, else the one that does.
Color get _onFill => ColorManager.readableInk(AppRole.onAccent, [AppRole.accent]);

/// A balance in a solid accent card: a title, an eye button that hides the figure, the figure itself (one line, scaled down to fit up to 9x10^15 and
/// past), and slots for a status chip, a main action ([AppBalanceAction]) and a strip under it ([AppBalanceStrip]).
/// The figure is [value] exactly as the server sent it (never a double); [hidden] draws dots in its place and is kept by the screen.
class AppBalanceCard extends StatelessWidget {
  const AppBalanceCard({
    super.key,
    required this.title,
    required this.value,
    required this.hidden,
    required this.onToggleHidden,
    this.toggleLabel,
    this.unit,
    this.chip,
    this.action,
    this.strip,
  });

  final String title;
  final Object? value;
  final bool hidden;
  final VoidCallback onToggleHidden;

  /// The accessibility label of the eye button (translated by the caller).
  final String? toggleLabel;

  /// The currency mark beside the figure (the screen builds it).
  final Widget? unit;
  final Widget? chip;
  final Widget? action;
  final Widget? strip;

  static const String hiddenText = '••••••';

  @override
  Widget build(BuildContext context) {
    final ink = _onFill;
    return Container(
      width: double.infinity,
      padding: EdgeInsets.all(18.r),
      decoration: BoxDecoration(color: AppRole.accent, borderRadius: BorderRadius.circular(24.r)),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Expanded(
                child: Text(title, maxLines: 1, overflow: TextOverflow.ellipsis, style: context.bodyMedium.size(14).w600.colorExt(ink)),
              ),
              if (chip != null) ...[AppSpace.sm.wBox, chip!],
              Semantics(
                button: true,
                label: toggleLabel,
                child: InkResponse(
                  key: const ValueKey('app_balance_toggle'),
                  onTap: onToggleHidden,
                  radius: 24.r,
                  child: SizedBox(
                    width: 44,
                    height: 44,
                    child: Icon(hidden ? Icons.visibility_off_outlined : Icons.visibility_outlined, size: AppSize.icon.w, color: ink),
                  ),
                ),
              ),
            ],
          ),
          AppSpace.xs.hBox,
          Row(
            children: [
              if (unit != null) ...[SizedBox(width: 34.w, height: 34.w, child: unit), AppSpace.sm.wBox],
              Expanded(
                child: hidden
                    ? Text(hiddenText, key: const ValueKey('app_balance_hidden'), maxLines: 1, style: context.bodyMedium.size(40).w800.colorExt(ink))
                    : AppNumText(value, adaptive: true, style: context.bodyMedium.size(40).w800.colorExt(ink)),
              ),
            ],
          ),
          if (action != null) ...[AppSpace.lg.hBox, action!],
          if (strip != null) ...[AppSpace.md.hBox, strip!],
        ],
      ),
    );
  }
}

/// The main button inside [AppBalanceCard]: full width, 48 high, filled with the card's ink and labelled in the card's fill.
class AppBalanceAction extends StatelessWidget {
  const AppBalanceAction({super.key, required this.label, required this.onTap, this.icon = Icons.add_rounded});

  final String label;

  /// Null disables it (a frozen agency): the same shape, faded.
  final VoidCallback? onTap;
  final IconData icon;

  @override
  Widget build(BuildContext context) {
    final fill = _onFill;
    final ink = ColorManager.readableInk(AppRole.accent, [fill]);
    return Opacity(
      opacity: onTap == null ? 0.4 : 1,
      child: Semantics(
        button: true,
        enabled: onTap != null,
        child: Material(
          color: fill,
          borderRadius: BorderRadius.circular(14.r),
          child: InkWell(
            onTap: onTap,
            borderRadius: BorderRadius.circular(14.r),
            child: SizedBox(
              height: 48.h,
              width: double.infinity,
              child: Row(
                mainAxisAlignment: MainAxisAlignment.center,
                children: [
                  Icon(icon, size: AppSize.icon.w, color: ink),
                  AppSpace.sm.wBox,
                  Flexible(child: Text(label, maxLines: 1, overflow: TextOverflow.ellipsis, style: context.bodyMedium.size(16).w800.colorExt(ink))),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }
}

/// The strip at the foot of [AppBalanceCard] (a pending request, "your balance is zero"): 40 high (44 when it is tapped), the card's ink on its own 16% wash,
/// the ink and fill of [AppMiniLabel.onAccentColors] (4.5:1 over the accent). Tappable with [onTap].
class AppBalanceStrip extends StatelessWidget {
  const AppBalanceStrip({super.key, required this.label, this.onTap});

  final String label;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final (Color fill, Color ink) = AppMiniLabel.onAccentColors;
    return Material(
      color: fill,
      borderRadius: BorderRadius.circular(AppRadius.md.r),
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(AppRadius.md.r),
        child: Container(
          constraints: BoxConstraints(minHeight: onTap == null ? 40.h : 44),
          padding: EdgeInsets.symmetric(horizontal: AppSpace.md.w, vertical: AppSpace.sm.h),
          alignment: AlignmentDirectional.centerStart,
          child: Row(
            children: [
              Expanded(child: Text(label, maxLines: 2, overflow: TextOverflow.ellipsis, style: context.bodyMedium.size(13).w600.colorExt(ink))),
              if (onTap != null) ForwardChevron(size: 12.w, color: ink),
            ],
          ),
        ),
      ),
    );
  }
}

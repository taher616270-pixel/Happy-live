import 'package:general/src/core/index.dart';
import 'package:general/src/features/moment/moment_assets.dart';
import 'package:general/src/features/moment/moment_strings.dart';

/// The gift button of a moment: a pill with the gift box and the number of gifts the moment has collected ("Gift" while there are none). It
/// pulses once when the number grows. Without [onTap] (the viewer's own moment) it is only the number. [onCover] is the look over a picture
/// (the full screen viewer): a white film and a white edge instead of the accent ones.
class MomentGiftButton extends StatefulWidget {
  const MomentGiftButton({super.key, required this.count, this.onTap, this.onCover = false});

  final int count;
  final VoidCallback? onTap;
  final bool onCover;

  /// How long the pulse takes when a gift arrives.
  static const Duration pulse = Duration(milliseconds: 300);

  @override
  State<MomentGiftButton> createState() => _MomentGiftButtonState();
}

class _MomentGiftButtonState extends State<MomentGiftButton> with SingleTickerProviderStateMixin {
  late final AnimationController _pulse = AnimationController(vsync: this, duration: MomentGiftButton.pulse);

  @override
  void didUpdateWidget(MomentGiftButton old) {
    super.didUpdateWidget(old);
    if (widget.count > old.count) _pulse.forward(from: 0);
  }

  @override
  void dispose() {
    _pulse.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final bool cover = widget.onCover;
    final Color ink = cover ? AppRole.onCover : AppRole.textPrimary;
    final String label = widget.count > 0 ? AppNum.adaptive(widget.count, tight: true) : MomentStrings.gift.tr();
    final pill = Container(
      key: const ValueKey('moment_gift_button'),
      height: 44.h,
      padding: EdgeInsetsDirectional.only(start: AppSpace.sm.w, end: AppSpace.md.w),
      decoration: BoxDecoration(
        color: cover ? AppRole.onCover.withValues(alpha: 0.16) : AppRole.accentSoft,
        borderRadius: BorderRadius.circular(AppRadius.full),
        border: Border.all(color: cover ? AppRole.onCover.withValues(alpha: 0.55) : AppRole.accent),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          Image.asset(MomentAssets.giftBox, width: 34.w, height: 34.w, excludeFromSemantics: true),
          AppSpace.xs.wBox,
          Text(label, key: const ValueKey('moment_gift_count'), style: AppText.body(context, color: ink).w800),
        ],
      ),
    );
    return Semantics(
      button: widget.onTap != null,
      label: '${MomentStrings.gift.tr()} $label',
      child: GestureDetector(
        behavior: HitTestBehavior.opaque,
        onTap: widget.onTap,
        child: AnimatedBuilder(
          animation: _pulse,
          builder: (_, child) {
            final double t = Curves.easeOut.transform(_pulse.value < 0.5 ? _pulse.value * 2 : (1 - _pulse.value) * 2);
            return Transform.scale(scale: 1 + 0.12 * t, child: child);
          },
          child: pill,
        ),
      ),
    );
  }
}

/// "Follow" as the design draws it on a moment: a small pill (32 high) in the soft accent with a plus.
class MomentFollowPill extends StatelessWidget {
  const MomentFollowPill({super.key, required this.label, required this.onTap, this.onCover = false});

  final String label;
  final VoidCallback onTap;
  final bool onCover;

  @override
  Widget build(BuildContext context) {
    final Color ink = onCover ? AppRole.onCover : AppRole.accentText;
    return Semantics(
      button: true,
      label: label,
      child: GestureDetector(
        key: const ValueKey('moment_follow_pill'),
        behavior: HitTestBehavior.opaque,
        onTap: onTap,
        child: Container(
          height: 32.h,
          padding: EdgeInsets.symmetric(horizontal: AppSpace.md.w),
          decoration: BoxDecoration(
            color: onCover ? AppRole.coverGlass : AppRole.accentSoft,
            borderRadius: BorderRadius.circular(AppRadius.full),
          ),
          child: Row(
            mainAxisSize: MainAxisSize.min,
            children: [
              AppSvgIcon(AppSvg.plus, size: 16, color: ink),
              AppSpace.xs.wBox,
              Text(label, maxLines: 1, style: AppText.preview(context, color: ink).w700),
            ],
          ),
        ),
      ),
    );
  }
}

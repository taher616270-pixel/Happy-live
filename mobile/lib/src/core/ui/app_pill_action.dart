import 'package:general/src/core/index.dart';

/// The small pill beside a name (the caller says "Follow", "Add", "Join"): an outline in the accent with the accent ink while it is still to do, and a quiet
/// sunken pill with the secondary ink once it is done (so a list does not shout about what is already done). The pill is 30 tall; its tap
/// area is 44. Nothing is sent here; the caller gives the label and what a tap does.
class AppPillAction extends StatelessWidget {
  const AppPillAction({super.key, required this.label, this.onTap, this.done = false});

  final String label;
  final VoidCallback? onTap;

  /// Already done: the quiet look.
  final bool done;

  static const double height = 30;
  static const double tapHeight = 44;

  @override
  Widget build(BuildContext context) {
    final Color ink = done ? AppRole.textSecondary : AppRole.actionInk;
    return Semantics(
      button: true,
      label: label,
      child: GestureDetector(
        key: const ValueKey('pill_action'),
        behavior: HitTestBehavior.opaque,
        onTap: onTap,
        child: SizedBox(
          height: tapHeight.h,
          child: Center(
            widthFactor: 1,
            child: Container(
              height: height.h,
              padding: EdgeInsets.symmetric(horizontal: AppSpace.md.w + 2.w),
              decoration: BoxDecoration(
                color: done ? AppRole.surfaceSunken : null,
                borderRadius: BorderRadius.circular(AppRadius.full),
                border: Border.all(color: done ? AppRole.border : AppRole.accentEdge, width: 1.5),
              ),
              child: Center(
                widthFactor: 1,
                child: Text(label, maxLines: 1, overflow: TextOverflow.ellipsis, style: AppText.preview(context, color: ink).w700),
              ),
            ),
          ),
        ),
      ),
    );
  }
}

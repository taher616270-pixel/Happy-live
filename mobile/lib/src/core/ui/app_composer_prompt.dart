import 'package:general/src/core/index.dart';

/// The "what is on your mind?" box at the top of a feed: the person's picture, a pill that looks like a field but is a button
/// (it opens the real composer), and an action icon at the end (a picture picker). Nothing is typed here.
class AppComposerPrompt extends StatelessWidget {
  const AppComposerPrompt({
    super.key,
    required this.avatar,
    required this.hint,
    this.onTap,
    this.actionIcon = AppSvg.image,
    this.actionLabel,
    this.onAction,
  });

  /// The person's picture at its own size (40).
  final Widget avatar;
  final String hint;

  /// A tap on the pill (and on the box around it when [onAction] is null).
  final VoidCallback? onTap;
  final AppSvg actionIcon;

  /// Spoken name of the action icon.
  final String? actionLabel;

  /// A tap on the icon; null makes it open the composer too.
  final VoidCallback? onAction;

  @override
  Widget build(BuildContext context) {
    final radius = BorderRadius.circular(AppRadius.lg.r);
    return Container(
      key: const ValueKey('composer_prompt'),
      decoration: BoxDecoration(color: AppRole.surface, borderRadius: radius, border: Border.all(color: AppRole.border)),
      padding: EdgeInsets.symmetric(horizontal: AppSpace.md.w, vertical: AppSpace.sm.h + 2.h),
      child: Row(
        children: [
          avatar,
          AppSpace.sm.wBox,
          Expanded(
            child: Semantics(
              button: true,
              label: hint,
              excludeSemantics: true,
              child: GestureDetector(
                key: const ValueKey('composer_prompt_pill'),
                behavior: HitTestBehavior.opaque,
                onTap: onTap,
                child: Container(
                  height: AppSize.avatarSm.h,
                  alignment: AlignmentDirectional.centerStart,
                  padding: EdgeInsets.symmetric(horizontal: AppSpace.md.w + 2.w),
                  decoration: BoxDecoration(color: AppRole.surfaceSunken, borderRadius: BorderRadius.circular(AppRadius.full)),
                  child: Text(hint, maxLines: 1, overflow: TextOverflow.ellipsis, style: AppText.body(context, color: AppRole.textSecondary)),
                ),
              ),
            ),
          ),
          AppSpace.sm.wBox,
          Semantics(
            button: true,
            label: actionLabel,
            child: GestureDetector(
              key: const ValueKey('composer_prompt_action'),
              behavior: HitTestBehavior.opaque,
              onTap: onAction ?? onTap,
              child: SizedBox(
                width: AppSize.rowMin.w - 4.w,
                height: AppSize.rowMin.h - 4.h,
                child: AppSvgIcon(actionIcon, size: AppSize.icon + 2, color: AppRole.actionInk),
              ),
            ),
          ),
        ],
      ),
    );
  }
}

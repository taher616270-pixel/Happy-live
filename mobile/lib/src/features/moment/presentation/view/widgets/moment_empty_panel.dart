import 'package:general/src/core/index.dart';

/// The panel of the moments' empty, no-results and failed states: a picture, a bold title (wraps to two lines), an optional line, and one
/// button of a fixed width (the design's 186 x 50 pill, so it does not shrink to its label).
class MomentEmptyPanel extends StatelessWidget {
  const MomentEmptyPanel({super.key, required this.art, required this.title, this.message, this.actionLabel, this.onAction, this.top});

  final Widget art;
  final String title;
  final String? message;
  final String? actionLabel;
  final VoidCallback? onAction;

  /// Kit units from the top: the panel sits there (under a search bar) instead of being centered in the space it has.
  final double? top;

  /// Where the no-results panel starts, under the search row.
  static const double underSearchBar = 128;

  /// The title size of the design (the kit ladder stops at 18), kit units.
  static const double titleSize = 22;

  /// The button's width, kit units.
  static const double buttonWidth = 186;

  @override
  Widget build(BuildContext context) {
    final bool pinned = top != null;
    return Align(
      alignment: pinned ? Alignment.topCenter : Alignment.center,
      child: Padding(
      padding: EdgeInsets.symmetric(horizontal: AppSpace.xxxl.w),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          if (pinned) SizedBox(height: top!.h),
          art,
          AppSpace.lg.hBox,
          Text(title.tr(), textAlign: TextAlign.center, style: AppText.heading(context).size(titleSize).copyWith(height: 1.4)),
          if (message != null && message!.isNotEmpty) ...[
            AppSpace.sm.hBox,
            Text(message!, textAlign: TextAlign.center, style: AppText.body(context, color: AppRole.textSecondary).copyWith(height: 1.4)),
          ],
          if (onAction != null) ...[
            AppSpace.xl.hBox,
            SizedBox(
              width: buttonWidth.w,
              child: AppButton(key: const ValueKey('moment_empty_action'), label: actionLabel ?? '', onPressed: onAction),
            ),
          ],
        ],
      ),
    ));
  }
}

import 'package:general/src/core/index.dart';

/// The bar of actions at the bottom of a screen (chat, follow, add friend): the buttons in one row, equal in width,
/// the same height, over the safe area with a hairline on top. Give it [AppButton]s of size md and it does the rest.
class AppActionBar extends StatelessWidget {
  const AppActionBar({super.key, required this.children, this.above});

  /// The buttons of the row, start to end.
  final List<Widget> children;

  /// A row over the buttons (accept / decline of a request), drawn in the same width.
  final Widget? above;

  @override
  Widget build(BuildContext context) {
    return DecoratedBox(
      decoration: BoxDecoration(
        color: AppRole.surface,
        border: Border(top: BorderSide(color: AppRole.border)),
      ),
      child: SafeArea(
        top: false,
        child: Padding(
          padding: EdgeInsets.symmetric(horizontal: AppSpace.lg.w, vertical: AppSpace.md.h),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              if (above != null) ...[above!, SizedBox(height: AppSpace.sm.h)],
              Row(
                children: [
                  for (var i = 0; i < children.length; i++) ...[
                    if (i > 0) SizedBox(width: AppSpace.sm.w),
                    Expanded(child: children[i]),
                  ],
                ],
              ),
            ],
          ),
        ),
      ),
    );
  }
}

import 'package:general/src/core/index.dart';

/// Makes a short panel (an empty or failed state) pullable: it fills the space it is given, always scrolls, and a pull down calls
/// [onRefresh]. A list pulls by itself; an empty state has nothing to scroll, so without this a pull on it does nothing.
/// Inside a parent with no height limit (already in a scroll view) it draws [child] as it is.
class AppPullable extends StatelessWidget {
  const AppPullable({super.key, required this.onRefresh, required this.child, this.color});

  final Future<void> Function() onRefresh;
  final Widget child;
  final Color? color;

  @override
  Widget build(BuildContext context) {
    return LayoutBuilder(
      builder: (context, box) {
        if (!box.hasBoundedHeight) return child;
        return RefreshIndicatorWidget(
          onRefresh: onRefresh,
          color: color,
          child: SingleChildScrollView(
            physics: const AlwaysScrollableScrollPhysics(),
            child: ConstrainedBox(
              constraints: BoxConstraints(minHeight: box.maxHeight, minWidth: box.maxWidth),
              child: child,
            ),
          ),
        );
      },
    );
  }
}

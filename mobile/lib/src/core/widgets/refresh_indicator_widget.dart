import 'package:general/src/core/index.dart';

class RefreshIndicatorWidget extends StatelessWidget {
  const RefreshIndicatorWidget({
    super.key,
    required this.onRefresh,
    required this.child,
    this.color,
    this.notificationPredicate = defaultScrollNotificationPredicate,
  });
  final Future<void> Function() onRefresh;
  final Widget child;

  /// Spinner color override. Screens that pin their colors pass the theme-independent
  /// a pinned colour so the indicator never follows the app theme;
  /// everywhere else the spinner is [AppRole.primaryEdge], a mark that reads 3:1 on the page whatever colour the admin picked.
  final Color? color;

  /// Which scroll notifications start the pull (a page built on a NestedScrollView pulls from its inner list, one level down).
  final ScrollNotificationPredicate notificationPredicate;
  @override
  Widget build(BuildContext context) {
    return RefreshIndicator.adaptive(
      strokeWidth: 2.0,
      color: color ?? AppRole.primaryEdge,
      backgroundColor: ColorManager.scaffoldBg,
      onRefresh: onRefresh,
      notificationPredicate: notificationPredicate,
      child: child,
    );
  }
}
